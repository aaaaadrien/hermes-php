<?php
/**
 * SshPassword
 * ===============================
 * Relay of the remote SSH credentials (username + password), with
 * OPTIONAL memory. Used by the password authentication flow (config
 * ssh.password_allowed): a second tab in the unlock modal, and
 * automatic re-ask when the server rejects the personal key
 * ("Permission denied").
 *
 * Two modes (one_shot column), same semantics as SshUnlock:
 *  - one_shot = 1 (default): the password is deposited encrypted
 *    (Crypto, AES-256-GCM) for the waiting tool call and CONSUMED on
 *    read — it never survives the call that asked for it;
 *  - one_shot = 0 : the user ticked "remember 5 minutes" in the modal:
 *    the line stays valid ssh.passphrase_duration seconds (300 by
 *    default) and the next calls to the SAME endpoint reuse it
 *    silently (same spirit as a remembered passphrase).
 *
 * Every deposit is timestamped (deposited_at) and bound to the remote
 * ENDPOINT it was submitted for (host + port + username, echoed by the
 * client from the ssh_password_required SSE event):
 *  - while the unlock modal waits, readDepositedSince() picks up a
 *    submission made in answer to the CURRENT call — even a remembered
 *    one (explicit tab choice) — while a credential remembered by an
 *    earlier call never hijacks a flow that is not asking for it;
 *  - a remembered line is only ever reused for the exact endpoint it
 *    was submitted for: a password remembered for host A is never
 *    sent to host B (the key flow must not be hijacked by an unrelated
 *    memory). An empty host means "endpoint unknown" (legacy/cached
 *    client): the line still answers the wait it was deposited for
 *    (wildcard in readDepositedSince) but is never auto-reused.
 *
 * Unlike a key passphrase, the password CANNOT be pre-validated
 * server-side (only the remote host can check it): a wrong password
 * surfaces as "Permission denied" and the tool re-asks (bounded).
 *
 * The password is NEVER stored in plaintext: no plaintext copy ever
 * touches the disk. Lines are purged on expiry, on key deletion and on
 * user deletion (cascade). See SshUnlock for the passphrase side.
 */

declare(strict_types=1);

namespace Hermes;

class SshPassword
{
    /**
     * Deposits the encrypted credentials of a user.
     *
     * @param int  $userId      user identifier
     * @param string $username  remote username
     * @param string $password  remote password
     * @param int  $durationSec validity duration (seconds)
     * @param bool $oneShot     true : consumed immediately on read
     *                          (never reused) ; false : optional
     *                          memory of the user (5 min)
     * @param string $host      remote host the credential was submitted
     *                          for (memory reuse key) ; '' = unknown
     * @param int $port         remote port (same role as $host)
     * @return int expiration timestamp (unix)
     */
    public static function store(int $userId, string $username, string $password, int $durationSec, bool $oneShot = true, string $host = '', int $port = 0): int
    {
        $durationSec = max(30, $durationSec);
        // Microseconds: allows distinguishing a deposit made during
        // the current wait from a memory of an earlier call even
        // within the same second (see readDepositedSince()).
        $depositedAt = (int) floor(microtime(true) * 1000000);
        $expiresAt = time() + $durationSec;
        Database::query(
            "INSERT INTO ssh_passwords (user_id, username, password_enc, expires_at, one_shot, deposited_at, host, port)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT(user_id) DO UPDATE SET
                username = excluded.username,
                password_enc = excluded.password_enc,
                expires_at = excluded.expires_at,
                one_shot = excluded.one_shot,
                deposited_at = excluded.deposited_at,
                host = excluded.host,
                port = excluded.port",
            [$userId, $username, Crypto::encrypt($password), $expiresAt, $oneShot ? 1 : 0, $depositedAt, $host, $port],
            'exec'
        );
        return $expiresAt;
    }

    /**
     * Returns the decrypted credentials, or null if absent/expired.
     * UNSCOPED (any endpoint): basic/legacy accessor, prefer readFor()
     * in the tool flow so a memory never leaks across endpoints.
     * A one_shot line is CONSUMED (deleted) on read; a remembered line
     * stays valid until expiration.
     *
     * @return array{username: string, password: string}|null
     */
    public static function read(int $userId): ?array
    {
        return self::materialize(self::query($userId, null, null, null, 'any'), $userId);
    }

    /**
     * Endpoint-scoped read for the tool fast paths: the line must match
     * host + port + username EXACTLY. Returns remembered or one-shot
     * lines; a one_shot line is consumed on read.
     *
     * @return array{username: string, password: string}|null
     */
    public static function readFor(int $userId, string $host, int $port, string $username): ?array
    {
        return self::materialize(self::query($userId, $host, $port, $username, 'any'), $userId);
    }

    /**
     * Endpoint-scoped ONE-SHOT-ONLY read: an explicit tab switch
     * deposited before the call (the user chose the password tab for
     * THIS call). Remembered lines are ignored (they are picked up by
     * readRememberedFor()). Consumed on read.
     *
     * @return array{username: string, password: string}|null
     */
    public static function readOneShotFor(int $userId, string $host, int $port, string $username): ?array
    {
        return self::materialize(self::query($userId, $host, $port, $username, 'one_shot'), $userId);
    }

    /**
     * Endpoint-scoped REMEMBERED-ONLY read: the user ticked "remember"
     * for THIS endpoint on an earlier call — the explicit 5-minute
     * preference reused silently (never consumed).
     *
     * @return array{username: string, password: string}|null
     */
    public static function readRememberedFor(int $userId, string $host, int $port, string $username): ?array
    {
        return self::materialize(self::query($userId, $host, $port, $username, 'remembered'), $userId);
    }

    /**
     * Like read(), but ONLY lines deposited at or after $sinceTs (unix
     * MICROSECONDS — see store()) are considered. Used while the unlock
     * modal waits: a submission made in answer to the CURRENT call
     * counts even when remembered (explicit tab choice), while a
     * credential remembered by an earlier call (deposited before
     * $sinceTs) never hijacks the wait. One_shot lines are still
     * consumed on read.
     *
     * Endpoint filter: lines whose host matches ($host, $port) are
     * accepted; a line deposited with an EMPTY host ("endpoint unknown"
     * — legacy/cached client that did not echo the event payload) acts
     * as a wildcard so the current call still gets its answer.
     *
     * @return array{username: string, password: string}|null
     */
    public static function readDepositedSince(int $userId, int $sinceTs, string $host = '', int $port = 0): ?array
    {
        self::purgeExpired();
        $row = Database::query(
            "SELECT username, password_enc, expires_at, one_shot FROM ssh_passwords
             WHERE user_id = ? AND deposited_at >= ? AND (host = '' OR (host = ? AND port = ?))",
            [$userId, $sinceTs, $host, $port]
        );
        return self::materialize($row, $userId);
    }

    /**
     * Like read(), but ONLY one_shot lines are considered: a remembered
     * password is never picked up by a flow that is not asking for it
     * (e.g. a key-authentication call must not be hijacked by a
     * remembered password deposited during a previous call).
     * UNSCOPED (any endpoint): basic/legacy accessor.
     *
     * @return array{username: string, password: string}|null
     */
    public static function readOneShot(int $userId): ?array
    {
        self::purgeExpired();
        $row = Database::query(
            "SELECT username, password_enc, expires_at FROM ssh_passwords WHERE user_id = ? AND one_shot = 1",
            [$userId]
        );
        if ($row === false || $row === null) {
            return null;
        }
        self::purge($userId);
        if ((int) $row['expires_at'] <= time()) {
            return null;
        }
        try {
            return [
                'username' => (string) $row['username'],
                'password' => Crypto::decrypt((string) $row['password_enc']),
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Builds the SELECT of a scoped read. $host/$port/$username = null
     * lifts the matching constraint; $mode filters the one_shot column
     * ('any' | 'one_shot' | 'remembered').
     *
     * @return array<string, mixed>|false|null
     */
    private static function query(int $userId, ?string $host, ?int $port, ?string $username, string $mode)
    {
        $sql = "SELECT username, password_enc, expires_at, one_shot FROM ssh_passwords WHERE user_id = ?";
        $params = [$userId];
        if ($mode === 'one_shot') {
            $sql .= " AND one_shot = 1";
        } elseif ($mode === 'remembered') {
            $sql .= " AND one_shot = 0";
        }
        if ($host !== null) {
            $sql .= " AND host = ? AND port = ?";
            $params[] = $host;
            $params[] = $port;
        }
        if ($username !== null) {
            $sql .= " AND username = ?";
            $params[] = $username;
        }
        return Database::query($sql, $params);
    }

    /**
     * Shared post-read handling: consumes one_shot lines (the password
     * never stays in the DB), drops expired/undecryptable lines.
     *
     * @param array<string, mixed>|false|null $row
     * @return array{username: string, password: string}|null
     */
    private static function materialize($row, int $userId): ?array
    {
        self::purgeExpired();
        if ($row === false || $row === null) {
            return null;
        }
        if ((int) $row['one_shot'] === 1) {
            // Immediate consumption: the password never stays in the DB.
            self::purge($userId);
        }
        if ((int) $row['expires_at'] <= time()) {
            self::purge($userId);
            return null;
        }
        try {
            return [
                'username' => (string) $row['username'],
                'password' => Crypto::decrypt((string) $row['password_enc']),
            ];
        } catch (\Throwable) {
            // Undecryptable (master key changed/lost): drop the line.
            self::purge($userId);
            return null;
        }
    }

    /** Purges the line of a user (rejected password, key deletion). */
    public static function purge(int $userId): void
    {
        Database::query("DELETE FROM ssh_passwords WHERE user_id = ?", [$userId], 'exec');
    }

    /** Opportunistic cleanup of expired lines (the table stays tiny). */
    private static function purgeExpired(): void
    {
        Database::query("DELETE FROM ssh_passwords WHERE expires_at <= ?", [time()], 'exec');
    }
}
