<?php
/**
 * SshKeys
 * ===============================
 * Users' personal SSH keys.
 *
 * Each user can register THEIR SSH private key: it is the ONLY
 * key used for all SSH commands issued by that user. Without a
 * registered key, no SSH command is possible.
 *
 * Storage: users table (ssh_private_key, ssh_key_fingerprint,
 * ssh_passphrase_requise). The key is stored ENCRYPTED in the
 * database (Crypto, AES-256-GCM; master key in a separate 0600
 * file). The database file itself is restricted (0600).
 *
 * The passphrase is never stored at registration time: it is
 * re-asked on every invocation of a protected SSH tool (SshUnlock),
 * unless the user checked "remember for 5 minutes" in the input
 * modal (encrypted row, reused while it is valid). The
 * ssh_passphrase_requise boolean only indicates that the key was
 * registered with a passphrase (therefore probably protected).
 *
 * Security rules:
 *  - the API NEVER returns the key content nor the passphrase
 *    (only a boolean + the public fingerprint);
 *  - the key is validated at registration via ssh-keygen: `-y`
 *    derives the public key (which also verifies the passphrase) and
 *    `-lf` computes the fingerprint;
 *  - the passphrase is never passed on the command line: it is
 *    provided to ssh/ssh-keygen through a temporary "askpass"
 *    script (0700, SSH_ASKPASS_REQUIRE=force);
 *  - the key is materialized in a temporary file (0600)
 *    only for the duration of one SSH run, deleted immediately
 *    afterwards (try/finally).
 */

declare(strict_types=1);

namespace Hermes;

class SshKeys
{
    // --- Public API ---------------------------------------------------------

    /**
     * Status of the user's key — the only form returned by the API.
     *
     * @return array{registered: bool, fingerprint: string, passphrase_required: bool}
     */
    public static function status(int $userId): array
    {
        $row = Database::query(
            'SELECT ssh_private_key, ssh_key_fingerprint, ssh_passphrase_requise FROM users WHERE id = ?',
            [$userId]
        );
        if ($row === false || $row === null) {
            return ['registered' => false, 'fingerprint' => '', 'passphrase_required' => false];
        }
        return [
            // Registration is judged on the PRESENCE of the key, not
            // on the fingerprint: old rows may have a key without a
            // fingerprint — the "Delete key" button must stay
            // accessible in that case.
            'registered' => trim((string) ($row['ssh_private_key'] ?? '')) !== '',
            'fingerprint' => (string) ($row['ssh_key_fingerprint'] ?? ''),
            'passphrase_required' => (int) ($row['ssh_passphrase_requise'] ?? 0) === 1,
        ];
    }

    /**
     * Registers (or replaces) the user's key, after
     * validation. The passphrase (if provided) is used ONLY to
     * validate the key: it is not stored here (the caller fills
     * the SshUnlock cache if it wishes).
     *
     * @throws \RuntimeException if the key or the passphrase is invalid
     * @return array{fingerprint: string}
     */
    public static function register(int $userId, string $privateKey, string $passphrase): array
    {
        [$tmp, $fingerprint] = self::validate($privateKey, $passphrase);
        try {
            Database::query(
                'UPDATE users SET ssh_private_key = ?, ssh_key_fingerprint = ?, ssh_passphrase_requise = ? WHERE id = ?',
                [
                    $privateKey !== '' ? Crypto::encrypt(trim($privateKey)) : null,
                    $fingerprint,
                    $passphrase !== '' ? 1 : 0,
                    $userId,
                ],
                'exec'
            );
        } finally {
            @unlink($tmp);
        }
        return ['fingerprint' => $fingerprint];
    }

    /**
     * Verifies a passphrase on the already registered key (the key is
     * materialized in a temporary file, ssh-keygen -y via
     * askpass).
     *
     * @throws \RuntimeException if no key is registered, or if
     *         the passphrase does not match
     */
    public static function verifyPassphrase(int $userId, string $passphrase): void
    {
        $stored = self::storedKey($userId);
        if ($stored === '') {
            throw new \RuntimeException(Lang::t('ssh.no_key_registered'));
        }
        [$tmp] = self::validate($stored, $passphrase);
        @unlink($tmp);
    }

    /** Deletes the user's key (no SSH command possible anymore). */
    public static function delete(int $userId): void
    {
        Database::query(
            'UPDATE users SET ssh_private_key = NULL, ssh_key_fingerprint = NULL, ssh_passphrase_requise = 0 WHERE id = ?',
            [$userId],
            'exec'
        );
    }

    /**
     * SSH credentials for a run: materializes the key in a
     * temporary 0600 file. Returns [path, fingerprint,
     * passphraseRequired], or null if the user has no registered key.
     *
     * The caller MUST delete the file after use (@unlink in a
     * finally). The passphrase itself is NOT returned: fetch it
     * from SshUnlock (or wait for it — see SshTools).
     *
     * @return array{0: string, 1: string, 2: bool}|null
     */
    public static function credentials(int $userId): ?array
    {
        self::cleanOrphans();
        $privateKey = self::storedKey($userId);
        if (trim($privateKey) === '') {
            return null;
        }
        $row = Database::query(
            'SELECT ssh_key_fingerprint, ssh_passphrase_requise FROM users WHERE id = ?',
            [$userId]
        );
        $dir = self::tempDir();
        $tmp = tempnam($dir, 'key_');
        if ($tmp === false) {
            throw new \RuntimeException(Lang::t('ssh.temp_key_failed'));
        }
        file_put_contents($tmp, rtrim($privateKey) . "\n");
        chmod($tmp, 0600);
        return [
            $tmp,
            (string) ($row['ssh_key_fingerprint'] ?? ''),
            (int) ($row['ssh_passphrase_requise'] ?? 0) === 1,
        ];
    }

    // --- Internal -----------------------------------------------------------

    /** User's decrypted private key ('' if none). */
    private static function storedKey(int $userId): string
    {
        $row = Database::query(
            'SELECT ssh_private_key FROM users WHERE id = ?',
            [$userId]
        );
        $storedEnc = (string) ($row['ssh_private_key'] ?? '');
        if ($storedEnc === '') {
            return '';
        }
        return Crypto::decrypt($storedEnc);
    }

    /**
     * Validates a key via ssh-keygen: writes to a temporary
     * file, derives the public key (which also verifies the
     * passphrase) and computes the fingerprint. Returns [temporary
     * file, fingerprint]; the caller must delete the temporary
     * file.
     *
     * @return array{0: string, 1: string}
     */
    private static function validate(string $privateKey, string $passphrase): array
    {
        $privateKey = trim($privateKey);
        if ($privateKey === '' || preg_match('/-----BEGIN [A-Z0-9 ]*PRIVATE KEY-----/', $privateKey) !== 1) {
            throw new \RuntimeException(Lang::t('ssh.key_invalid_format'));
        }

        $dir = self::tempDir();
        $tmp = tempnam($dir, 'key_valid_');
        if ($tmp === false) {
            throw new \RuntimeException(Lang::t('ssh.temp_file_failed'));
        }
        file_put_contents($tmp, $privateKey . "\n");
        chmod($tmp, 0600);

        $askpass = null;
        try {
            // Public key derivation: fails if the key is
            // invalid or if the passphrase is wrong (an unprotected
            // key ignores the passphrase). The passphrase goes
            // through askpass, never on the command line.
            $env = [];
            if ($passphrase !== '') {
                $askpass = Ssh::writeAskpass($passphrase);
                $env = Ssh::envWithAskpass($askpass);
            }
            [$code, $output] = self::run(['ssh-keygen', '-y', '-f', $tmp], $env);
            if ($code !== 0 || trim($output) === '') {
                throw new \RuntimeException(
                    $passphrase === ''
                        ? Lang::t('ssh.key_invalid')
                        : Lang::t('ssh.key_or_passphrase_invalid')
                );
            }

            // Fingerprint: computed from a temporary .pub file
            // derived from the previous step. ssh-keygen -lf CANNOT
            // load a PEM-encrypted RSA private key alone (the public
            // part is not embedded and -l does not prompt for the
            // passphrase): the derived public key works for
            // all formats, encrypted or not.
            $pub = $tmp . '.pub';
            file_put_contents($pub, rtrim($output) . "\n");
            try {
                [, $fpOutput] = self::run(['ssh-keygen', '-lf', $pub]);
                $fingerprint = self::extractFingerprint($fpOutput);
                if ($fingerprint === '') {
                    // -E sha256 fallback: very old
                    // OpenSSH versions defaulted to MD5 (xx:xx:… format).
                    [, $fpOutput] = self::run(['ssh-keygen', '-E', 'sha256', '-lf', $pub]);
                    $fingerprint = self::extractFingerprint($fpOutput);
                }
            } finally {
                @unlink($pub);
            }
            if ($fingerprint === '') {
                throw new \RuntimeException(Lang::t('ssh.fingerprint_failed'));
            }
            return [$tmp, $fingerprint];
        } catch (\Throwable $e) {
            @unlink($tmp);
            throw $e;
        } finally {
            if ($askpass !== null) {
                @unlink($askpass);
            }
        }
    }

    /**
     * Extracts a fingerprint from `ssh-keygen -lf` output (SHA256:… or
     * old MD5 format xx:xx:…), or '' if none is found.
     */
    private static function extractFingerprint(string $output): string
    {
        if (preg_match('/SHA256:\S+/', $output, $m) === 1) {
            return $m[0];
        }
        if (preg_match('/\b(?:[0-9a-f]{2}:){15}[0-9a-f]{2}\b/i', $output, $m) === 1) {
            return $m[0];
        }
        return '';
    }

    /**
     * Runs a command capturing stdout/stderr (short outputs:
     * ssh-keygen only produces a few lines).
     *
     * @param list<string> $cmd
     * @param array<string,string> $env full environment (empty = inherited)
     * @return array{0: int, 1: string, 2: string} [code, stdout, stderr]
     */
    private static function run(array $cmd, array $env = []): array
    {
        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($cmd, $descriptors, $pipes, null, $env !== [] ? $env : null);
        if (!is_resource($proc)) {
            throw new \RuntimeException(Lang::t('ssh.ssh_keygen_failed'));
        }
        $output = (string) stream_get_contents($pipes[1]);
        $errOutput = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        return [$code, $output, $errOutput];
    }

    /** Directory for temporary files (data/ssh, 0700). */
    private static function tempDir(): string
    {
        $dir = HERMES_DATA_DIR . '/ssh';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        return $dir;
    }

    /** Occasional cleanup of orphaned temporary files (> 1 h). */
    private static function cleanOrphans(): void
    {
        if (random_int(1, 50) !== 1) {
            return;
        }
        $dir = HERMES_DATA_DIR . '/ssh';
        $files = array_merge(glob($dir . '/key_*') ?: [], glob($dir . '/askpass_*') ?: []);
        foreach ($files as $file) {
            if (time() - (int) @filemtime($file) > 3600) {
                @unlink($file);
            }
        }
    }
}
