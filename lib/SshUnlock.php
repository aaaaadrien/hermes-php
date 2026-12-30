<?php
/**
 * SshUnlock
 * ===============================
 * Transmission of the SSH key passphrase, with OPTIONAL
 * memorization.
 *
 * Two modes (one_shot column):
 *  - one_shot = 1 (default): the passphrase is deposited encrypted
 *    (Crypto, AES-256-GCM) for the waiting tool call and
 *    CONSUMED on read — it never survives the call that asked for
 *    it (re-asked on every invocation);
 *  - one_shot = 0: the user checked "remember for 5 minutes"
 *    in the modal: the line stays valid for ssh.passphrase_duration
 *    seconds (300 by default) and the next calls reuse it
 *    without re-asking the passphrase.
 *
 * Every deposit is timestamped (deposited_at): while the modal
 * waits, readDepositedSince() picks up a submission made in answer
 * to the CURRENT call — even a remembered one (explicit tab
 * choice) — while a credential remembered by an earlier call never
 * diverts a flow that is not asking for it.
 *
 * During a chat, the blocked SSH tool call waits here (polled by
 * SshTools), while the frontend receives the SSE
 * ssh_passphrase_required event and a second worker delivers the
 * passphrase through POST /api/ssh/unlock.
 *
 * The passphrase is NEVER stored in plaintext: no plaintext copy
 * ever touches the disk. Lines are purged on expiry, on key
 * deletion and on user deletion (cascade).
 */

declare(strict_types=1);

namespace Hermes;

class SshUnlock
{
    /**
     * Deposits the user's encrypted passphrase.
     *
     * @param int  $userId      user identifier
     * @param int  $durationSec validity duration (seconds)
     * @param bool $oneShot     true: consumed immediately on read
     *                          (never reused); false: optional
     *                          memory of the user (5 min)
     * @return int expiration timestamp (unix)
     */
    public static function store(int $userId, string $passphrase, int $durationSec, bool $oneShot = true): int
    {
        $durationSec = max(30, $durationSec);
        $expiresAt = time() + $durationSec;
        // Microseconds: allows distinguishing a deposit made during
        // the current wait from a memory of an earlier call even
        // within the same second (see readDepositedSince()).
        Database::query(
            "INSERT INTO ssh_unlocks (user_id, passphrase_enc, expires_at, one_shot, deposited_at)
             VALUES (?, ?, ?, ?, ?)
             ON CONFLICT(user_id) DO UPDATE SET
                passphrase_enc = excluded.passphrase_enc,
                expires_at = excluded.expires_at,
                one_shot = excluded.one_shot,
                deposited_at = excluded.deposited_at",
            [$userId, Crypto::encrypt($passphrase), $expiresAt, $oneShot ? 1 : 0, (int) (microtime(true) * 1000000)],
            'exec'
        );
        return $expiresAt;
    }

    /**
     * Returns the decrypted passphrase, or null if absent/expired.
     * A one_shot line is CONSUMED (deleted) on read; a remembered
     * line stays valid until expiration.
     */
    public static function read(int $userId): ?string
    {
        self::purgeExpired();
        $row = Database::query(
            "SELECT passphrase_enc, expires_at, one_shot FROM ssh_unlocks WHERE user_id = ?",
            [$userId]
        );
        if ($row === false || $row === null) {
            return null;
        }
        if ((int) $row['one_shot'] === 1) {
            // Immediate consumption: the passphrase never stays in the database.
            self::purge($userId);
        }
        if ((int) $row['expires_at'] <= time()) {
            self::purge($userId);
            return null;
        }
        try {
            return Crypto::decrypt((string) $row['passphrase_enc']);
        } catch (\Throwable) {
            // Undecryptable (master key changed/lost): drop the line.
            self::purge($userId);
            return null;
        }
    }

    /**
     * One-shot-only variant (cross-read from the password flow):
     * returns the passphrase only if a ONE-SHOT line was deposited
     * (an explicit submission — e.g. the user switched back to the
     * key tab in the modal). A remembered line belongs to the key
     * flow and is NEVER returned here: a credential memorized by an
     * earlier call must not divert a flow that is not asking for it.
     * Consumed on read.
     */
    public static function readOneShot(int $userId): ?string
    {
        self::purgeExpired();
        $row = Database::query(
            "SELECT passphrase_enc FROM ssh_unlocks WHERE user_id = ? AND one_shot = 1 AND expires_at > ?",
            [$userId, time()]
        );
        if ($row === false || $row === null) {
            return null;
        }
        self::purge($userId);
        try {
            return Crypto::decrypt((string) $row['passphrase_enc']);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Reads the credential deposited since $sinceUs (microseconds)
     * for the CURRENT user, in any mode (one-shot or remembered):
     * while the modal waits, the user is answering the CURRENT call,
     * so a remembered submission counts too (explicit tab choice). A
     * one-shot deposit is consumed on read; a remembered deposit
     * stays for the next calls. Only deposits made after $sinceUs
     * are considered: a credential memorized by an EARLIER call must
     * never divert the current flow.
     *
     * @param int $sinceUs wait-start timestamp (microseconds)
     */
    public static function readDepositedSince(int $userId, int $sinceUs): ?string
    {
        self::purgeExpired();
        $row = Database::query(
            "SELECT passphrase_enc, one_shot FROM ssh_unlocks
             WHERE user_id = ? AND deposited_at > ? AND expires_at > ?",
            [$userId, $sinceUs, time()]
        );
        if ($row === false || $row === null) {
            return null;
        }
        if ((int) $row['one_shot'] === 1) {
            self::purge($userId);
        }
        try {
            return Crypto::decrypt((string) $row['passphrase_enc']);
        } catch (\Throwable) {
            self::purge($userId);
            return null;
        }
    }

    /** Purges a user's line (key replacement, deletion). */
    public static function purge(int $userId): void
    {
        Database::query("DELETE FROM ssh_unlocks WHERE user_id = ?", [$userId], 'exec');
    }

    /** Opportunistic cleanup of expired lines (the table stays tiny). */
    private static function purgeExpired(): void
    {
        Database::query("DELETE FROM ssh_unlocks WHERE expires_at <= ?", [time()], 'exec');
    }
}
