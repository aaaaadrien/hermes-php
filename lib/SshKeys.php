<?php
/**
 * SshKeys
 * ===============================
 * Clés SSH personnelles des utilisateurs.
 *
 * Chaque utilisateur peut enregistrer SA clé SSH privée : c'est la
 * SEULE clé utilisée pour toutes les commandes SSH émises par cet
 * utilisateur. Sans clé enregistrée, aucune commande SSH n'est
 * possible.
 *
 * Stockage : table users (ssh_private_key, ssh_key_fingerprint,
 * ssh_passphrase_requise). La clé est stockée CHIFFRÉE en base
 * (Crypto, AES-256-GCM ; master key dans un fichier séparé 0600). Le
 * fichier de base lui-même est réservé (0600).
 *
 * La passphrase n'est jamais stockée à l'enregistrement : elle est
 * redemandée à chaque invocation d'outil SSH protégée (SshUnlock),
 * sauf si l'utilisateur a coché « mémoriser 5 minutes » dans la modale
 * de saisie (ligne chiffrée, réutilisée tant qu'elle est valide). Le
 * booléen ssh_passphrase_requise indique seulement que la clé a été
 * enregistrée avec une passphrase (donc probablement protégée).
 *
 * Règles de sécurité :
 *  - l'API ne renvoie JAMAIS le contenu de la clé ni la passphrase
 *    (uniquement un booléen + l'empreinte publique) ;
 *  - la clé est validée à l'enregistrement via ssh-keygen : `-y`
 *    dérive la clé publique (ce qui vérifie aussi la passphrase) et
 *    `-lf` calcule l'empreinte ;
 *  - la passphrase n'est jamais passée en ligne de commande : elle
 *    est fournie à ssh/ssh-keygen via un script « askpass » temporaire
 *    (0700, SSH_ASKPASS_REQUIRE=force) ;
 *  - la clé est matérialisée dans un fichier temporaire (0600)
 *    uniquement pour la durée d'un run SSH, supprimé immédiatement
 *    ensuite (try/finally).
 */

declare(strict_types=1);

namespace Hermes;

class SshKeys
{
    // --- API publique ---------------------------------------------------------

    /**
     * Statut de la clé de l'utilisateur — seule forme renvoyée par l'API.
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
            // L'enregistrement est jugé sur la PRÉSENCE de la clé, pas
            // sur l'empreinte : des lignes anciennes peuvent avoir une
            // clé sans empreinte — le bouton « Supprimer la clé » doit
            // rester accessible dans ce cas.
            'registered' => trim((string) ($row['ssh_private_key'] ?? '')) !== '',
            'fingerprint' => (string) ($row['ssh_key_fingerprint'] ?? ''),
            'passphrase_required' => (int) ($row['ssh_passphrase_requise'] ?? 0) === 1,
        ];
    }

    /**
     * Enregistre (ou remplace) la clé de l'utilisateur, après
     * validation. La passphrase (si fournie) ne sert QU'à valider la
     * clé : elle n'est pas stockée ici (l'appelant remplit le cache
     * SshUnlock s'il le souhaite).
     *
     * @throws \RuntimeException si la clé ou la passphrase est invalide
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
     * Vérifie une passphrase sur la clé déjà enregistrée (la clé est
     * matérialisée dans un fichier temporaire, ssh-keygen -y via
     * askpass).
     *
     * @throws \RuntimeException si aucune clé n'est enregistrée, ou si
     *         la passphrase ne correspond pas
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

    /** Supprime la clé de l'utilisateur (plus aucune commande SSH possible). */
    public static function delete(int $userId): void
    {
        Database::query(
            'UPDATE users SET ssh_private_key = NULL, ssh_key_fingerprint = NULL, ssh_passphrase_requise = 0 WHERE id = ?',
            [$userId],
            'exec'
        );
    }

    /**
     * Credentials SSH pour un run : matérialise la clé dans un fichier
     * temporaire 0600. Renvoie [chemin, empreinte, passphraseRequired],
     * ou null si l'utilisateur n'a pas de clé enregistrée.
     *
     * L'appelant DOIT supprimer le fichier après usage (@unlink dans un
     * finally). La passphrase elle-même n'est PAS renvoyée : la
     * récupérer dans SshUnlock (ou l'attendre — voir SshTools).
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

    // --- Interne -----------------------------------------------------------

    /** Clé privée déchiffrée de l'utilisateur ('' si aucune). */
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
     * Valide une clé via ssh-keygen : écriture dans un fichier
     * temporaire, dérivation de la clé publique (vérifie aussi la
     * passphrase) et calcul de l'empreinte. Renvoie [fichier
     * temporaire, empreinte] ; l'appelant doit supprimer le fichier
     * temporaire.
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
            // Dérivation de la clé publique : échoue si la clé est
            // invalide ou si la passphrase est fausse (une clé non
            // protégée ignore la passphrase). La passphrase passe par
            // askpass, jamais en ligne de commande.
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

            // Empreinte : calculée depuis un fichier .pub temporaire
            // dérivé de l'étape précédente. ssh-keygen -lf sait PAS
            // charger une clé privée RSA PEM chiffrée seule (la partie
            // publique n'y est pas embarquée et -l ne saisit pas la
            // passphrase) : la clé publique dérivée fonctionne pour
            // tous les formats, chiffrés ou non.
            $pub = $tmp . '.pub';
            file_put_contents($pub, rtrim($output) . "\n");
            try {
                [, $fpOutput] = self::run(['ssh-keygen', '-lf', $pub]);
                $fingerprint = self::extractFingerprint($fpOutput);
                if ($fingerprint === '') {
                    // Secours -E sha256 : de très vieilles versions
                    // d'OpenSSH défautaient à MD5 (format xx:xx:…).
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
     * Extrait une empreinte d'une sortie `ssh-keygen -lf` (SHA256:… ou
     * ancien format MD5 xx:xx:…), ou '' si aucune n'est trouvée.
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
     * Exécute une commande en capturant stdout/stderr (sorties courtes :
     * ssh-keygen ne produit que quelques lignes).
     *
     * @param list<string> $cmd
     * @param array<string,string> $env environnement complet (vide = hérité)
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

    /** Répertoire des fichiers temporaires (data/ssh, 0700). */
    private static function tempDir(): string
    {
        $dir = HERMES_DATA_DIR . '/ssh';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        return $dir;
    }

    /** Suppression occasionnelle des fichiers temporaires orphelins (> 1 h). */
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
