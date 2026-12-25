<?php
/**
 * SshUnlock
 * ===============================
 * Transmission de la passphrase de la clé SSH, avec mémorisation
 * OPTIONNELLE.
 *
 * Deux modes (colonne one_shot) :
 *  - one_shot = 1 (défaut) : la passphrase est déposée chiffrée
 *    (Crypto, AES-256-GCM) pour l'appel d'outil en attente et
 *    CONSOMMÉE dès sa lecture — elle ne survit jamais à l'appel qui
 *    la demande (redemandée à chaque invocation) ;
 *  - one_shot = 0 : l'utilisateur a coché « mémoriser 5 minutes »
 *    dans la modale : la ligne reste valide ssh.passphrase_duration
 *    secondes (300 par défaut), les appels suivants l'utilisent
 *    sans redemander la passphrase.
 *
 * Pendant un chat, un appel d'outil SSH bloqué attend ici (wait()) :
 * le client web est notifié par un événement SSE, ouvre une modale,
 * et POST /api/ssh/unlock dépose la passphrase depuis un autre
 * worker ; la boucle d'attente récupère la valeur par polling.
 *
 * La passphrase n'est JAMAIS stockée en clair : aucune copie en clair
 * ne touche le disque. Les lignes sont purgées à expiration, à la
 * suppression de la clé et à la suppression de l'utilisateur
 * (cascade).
 */

declare(strict_types=1);

namespace Hermes;

class SshUnlock
{
    /**
     * Dépose la passphrase chiffrée d'un utilisateur.
     *
     * @param int  $durationSec Durée de validité (secondes)
     * @param bool $oneShot  true : consommation immédiate à la lecture
     *                       (jamais réutilisée) ; false : mémorisation
     *                       optionnelle de l'utilisateur (5 min)
     * @return int Horodatage d'expiration (unix)
     */
    public static function store(int $userId, string $passphrase, int $durationSec, bool $oneShot = true): int
    {
        $durationSec = max(30, $durationSec);
        $expiresAt = time() + $durationSec;
        Database::query(
            "INSERT INTO ssh_unlocks (user_id, passphrase_enc, expires_at, one_shot)
             VALUES (?, ?, ?, ?)
             ON CONFLICT(user_id) DO UPDATE SET
                passphrase_enc = excluded.passphrase_enc,
                expires_at = excluded.expires_at,
                one_shot = excluded.one_shot",
            [$userId, Crypto::encrypt($passphrase), $expiresAt, $oneShot ? 1 : 0],
            'exec'
        );
        return $expiresAt;
    }

    /**
     * Renvoie la passphrase déchiffrée, ou null si absente/expirée.
     * Une ligne one_shot est CONSOMMÉE (supprimée) dès sa lecture ;
     * une ligne mémorisée reste valide jusqu'à expiration.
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
            // Consommation immédiate : la passphrase ne reste jamais en base.
            self::purge($userId);
        }
        if ((int) $row['expires_at'] <= time()) {
            self::purge($userId);
            return null;
        }
        try {
            return Crypto::decrypt((string) $row['passphrase_enc']);
        } catch (\Throwable) {
            // Indéchiffrable (master key changée/perdue) : on jette la ligne.
            self::purge($userId);
            return null;
        }
    }

    /**
     * Attend (en polling) que la passphrase soit déposée.
     * Utilisé pendant un tour d'outils : le flux chat reste ouvert,
     * le client a reçu un événement SSE et affiche la modale.
     *
     * @return string|null La passphrase, ou null si timeout/abandon
     */
    public static function wait(int $userId, int $timeoutSec, callable $tick): ?string
    {
        $deadline = microtime(true) + max(1, $timeoutSec);
        while (microtime(true) < $deadline) {
            $pass = self::read($userId);
            if ($pass !== null) {
                return $pass;
            }
            $tick();          // heartbeat + vérification d'arrêt
            usleep(500000);   // 500 ms
        }
        return null;
    }

    /** Purge la ligne d'un utilisateur (remplacement de clé, suppression). */
    public static function purge(int $userId): void
    {
        Database::query("DELETE FROM ssh_unlocks WHERE user_id = ?", [$userId], 'exec');
    }

    /** Nettoyage opportuniste des lignes expirées (la table reste minuscule). */
    private static function purgeExpired(): void
    {
        Database::query("DELETE FROM ssh_unlocks WHERE expires_at <= ?", [time()], 'exec');
    }
}
