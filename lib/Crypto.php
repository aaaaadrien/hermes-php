<?php
/**
 * Crypto
 * ===============================
 * Chiffrement au repos des valeurs sensibles (clé privée SSH de
 * l'utilisateur). Les valeurs sont stockées CHIFFRÉES dans SQLite
 * (AES-256-GCM via OpenSSL) : une base volée/copiée n'expose pas
 * directement les secrets.
 *
 * Master key : 32 octets aléatoires, générés à la première utilisation
 * et stockés dans un fichier local (data/secret/master.key, 0600). Ce
 * fichier doit être sauvegardé ENSEMBLE à la base : sans lui, les
 * valeurs chiffrées sont indécryptables (et il ne doit jamais être
 * régénéré).
 *
 * Format stocké en base :
 *   enc:v1:<base64(nonce 12 o || ciphertext || tag GCM 16 o)>
 * GCM assure aussi l'intégrité : toute altération de la valeur est
 * détectée au déchiffrement.
 */

declare(strict_types=1);

namespace Hermes;

class Crypto
{
    /** Préfixe identifiant une valeur chiffrée (format version 1). */
    public const PREFIX = 'enc:v1:';

    private const KEY_SIZE = 32;
    private const NONCE_SIZE = 12;
    private const TAG_SIZE = 16;
    private const CIPHER = 'aes-256-gcm';

    /** @var string|null Master key en cache (octets bruts, par processus). */
    private static ?string $masterKey = null;

    // --- API publique ------------------------------------------------------

    /** La valeur est-elle au format chiffré (préfixe enc:v1:) ? */
    public static function isEncrypted(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }

    /** Chiffre une valeur en clair : enc:v1:<base64(nonce||cipher||tag)>. */
    public static function encrypt(string $plain): string
    {
        $nonce = random_bytes(self::NONCE_SIZE);
        $tag = '';
        $ct = openssl_encrypt($plain, self::CIPHER, self::masterKey(), OPENSSL_RAW_DATA, $nonce, $tag);
        if ($ct === false) {
            throw new \RuntimeException('Échec du chiffrement : ' . (openssl_error_string() ?: 'erreur inconnue') . '.');
        }
        return self::PREFIX . base64_encode($nonce . $ct . $tag);
    }

    /**
     * Déchiffre une valeur stockée. Une valeur SANS préfixe enc:v1: est
     * renvoyée telle quelle (legacy en clair — l'appelant doit la
     * rechiffrer).
     */
    public static function decrypt(string $stored): string
    {
        if (!self::isEncrypted($stored)) {
            return $stored;
        }
        $bin = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($bin === false || strlen($bin) < self::NONCE_SIZE + self::TAG_SIZE) {
            throw new \RuntimeException('Valeur chiffrée illisible (format invalide).');
        }
        $plain = openssl_decrypt(
            substr($bin, self::NONCE_SIZE, -self::TAG_SIZE),
            self::CIPHER,
            self::masterKey(),
            OPENSSL_RAW_DATA,
            substr($bin, 0, self::NONCE_SIZE),
            substr($bin, -self::TAG_SIZE)
        );
        if ($plain === false) {
            throw new \RuntimeException('Déchiffrement impossible : master key erronée ou valeur altérée.');
        }
        return $plain;
    }

    // --- Interne -----------------------------------------------------------

    /** Master key (octets bruts) : lue du fichier, ou générée à la volée. */
    private static function masterKey(): string
    {
        if (self::$masterKey !== null) {
            return self::$masterKey;
        }
        $file = self::keyFile();

        if (is_file($file)) {
            $bin = base64_decode(trim((string) file_get_contents($file)), true);
            if ($bin === false || strlen($bin) !== self::KEY_SIZE) {
                throw new \RuntimeException(
                    'Master key illisible (' . $file . ') : 32 octets en base64 attendus. '
                    . 'Ne la regénérez PAS : sans la clé d\'origine, les valeurs chiffrées '
                    . 'avec elle sont indécryptables.'
                );
            }
            return self::$masterKey = $bin;
        }

        // Génération : écriture atomique (fichier temporaire + rename), 0600.
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Impossible de créer le répertoire de la master key (' . $dir . ').');
        }
        $raw = random_bytes(self::KEY_SIZE);
        $tmp = tempnam($dir, '.master_');
        if ($tmp === false || @file_put_contents($tmp, base64_encode($raw) . "\n") === false) {
            if (is_string($tmp)) {
                @unlink($tmp);
            }
            throw new \RuntimeException('Impossible d\'écrire la master key (' . $file . ').');
        }
        chmod($tmp, 0600);
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            throw new \RuntimeException('Impossible d\'installer la master key (' . $file . ').');
        }
        return self::$masterKey = $raw;
    }

    /** Chemin du fichier de master key (data/secret/master.key). */
    private static function keyFile(): string
    {
        return HERMES_DATA_DIR . '/secret/master.key';
    }
}
