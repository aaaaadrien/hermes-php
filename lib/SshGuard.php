<?php
/**
 * SshGuard
 * ===============================
 * Garde-fou « lecture seule » des commandes SSH.
 *
 * En mode lecture seule, la commande demandée est comparée à une liste
 * de motifs PCRE : motifs INTÉGRÉS ci-dessous (reprise fidèle de maki,
 * liste volontairement conservatrice — un faux positif bloquera une
 * commande inoffensive, mieux vaut basculer en lecture/écriture que
 * casser une machine) + motifs AJOUTÉS par l'admin via la config
 * ssh.motifs_blocage_lecture (modifiable via l'UI admin).
 *
 * Les motifs intégrés ne peuvent pas être retirés : isolation minimale
 * garantie même avec une vieille config sans section ssh.
 *
 * Limites assumées (documentées pour l'admin) :
 *  - c'est un garde-fou CONTRE LES ACCIDENTS, pas une sandbox : un
 *    utilisateur déterminé peut contourner une liste de motifs
 *    (obfuscation, encodage...). La vraie isolation vient du compte
 *    distant (utilisateur sans droits, sudo restreint) et de la clé
 *    SSH enregistrée par l'utilisateur ;
 *  - un motif mal formé est ignoré (pas de crash).
 */

declare(strict_types=1);

namespace Hermes;

class SshGuard
{
    /**
     * Motifs par défaut (reprise de maki : guard.readonly_blocked_patterns).
     * Tout ce qui écrit, supprime, déplace, installe, redémarre, change
     * des droits, des comptes, le réseau, les disques, les conteneurs.
     *
     * @var list<string>
     */
    public const DEFAULT_PATTERNS = [
        // Suppression / déplacement / copie / écrasement
        '/\b(rm|rmdir|mv|cp|dd|shred|wipe|wipefs|unlink)\b/',
        '/\btee\b/',
        '/\b(truncate|touch|ln|mkdir)\b/',
        // Redirections vers fichier : exclut les comparaisons (>=, =>),
        // les duplications de descripteurs (>&2) et /dev/null.
        '/>{1,2}(?![=&])\s*(?!\/dev\/null\b)\S/',
        // Édition en place
        '/\bsed\b[^\n]*\s-i\b/',
        '/\b(vi|vim|nano|emacs)\b/',
        // Services / init
        '/\bsystemctl\s+(start|stop|restart|reload|try-restart|force-reload|enable|disable|mask|unmask|kill|edit|link|preset|daemon-reload|set-default|set-property)\b/',
        '/\bservice\s+\S+\s+(start|stop|restart|reload|force-reload)\b/',
        '/\bchkconfig\s+\S+\s+(on|off|reset)\b/',
        '/\b(reboot|shutdown|halt|poweroff|init\s+[06])\b/',
        '/\bhostnamectl\s+set-/',
        '/\btimedatectl\s+set-/',
        '/\bdate\s+(-s|--set)\b/',
        // Conteneurs (verbes d'écriture) — docker|podman|nerdctl
        '/\b(docker|podman|nerdctl)\s+(run|exec|restart|stop|start|rm|pull|build|create|kill|update|pause|unpause|cp|import|load|commit|tag|push|volume|network\s+(create|rm|connect|disconnect))\b/',
        '/\b(docker|podman|nerdctl)\s+compose\s+(up|down|restart|start|stop|create|rm|pull|build|run|exec)\b/',
        // Kubernetes
        '/\bkubectl\s+(apply|delete|create|patch|replace|edit|run|expose|scale|rollout|label|annotate|cordon|uncordon|drain|taint|set|cp|copy)\b/',
        // Gestion de paquets
        '/\b(apt|apt-get|yum|dnf|zypper|pacman)\s+(install|remove|purge|update|upgrade|dist-upgrade|autoremove|clean)\b/',
        '/\b(npm|pnpm|yarn|pip|pip3|composer|gem|cargo)\s+(install|i|add|update|upgrade|uninstall|remove)\b/',
        // Processus
        '/\b(kill|pkill|killall)\s/',
        // Permissions / ownership / SELinux
        '/\b(chmod|chown|chattr|setfacl|setenforce|restorecon)\b/',
        // Comptes / groupes ("passwd" en commande, pas dans un chemin
        // comme /etc/passwd — la lecture de ce fichier est autorisée).
        '/\b(useradd|userdel|usermod|groupadd|groupdel|groupmod|adduser|deluser|addgroup|chage)\b|(^|[|;&]\s*)passwd\s/',
        // Réseau / pare-feu
        '/\b(iptables|ip6tables|nft|ufw|firewall-cmd)\b/',
        '/\bip\s+(link|addr|route|rule|neigh)\b[^\n]*\b(set|add|del|delete|change|replace|append|flush)\b/',
        '/\bethtool\s+-[sGK]/',
        '/\b(ifconfig|ifup|ifdown)\s+\S+/',
        // Disque / montage ("format" n'est bloqué qu'en commande, pas
        // dans une option --format).
        '/\b(mkfs(\.\w+)?|fdisk|sfdisk|parted|mount|umount|swapoff|swapon|losetup|lvreduce|lvremove|vgreduce|pvremove)\b|(^|[|;&]\s*)format\s/',
        // Noyau
        '/\b(modprobe|rmmod|insmod|sysctl\s+(-w|--write))\b/',
        // Tâches planifiées
        '/\bcrontab\s+(-e|-r)\b/',
        '/\|\s*crontab\b/',
        '/\bat\s+-[fmtrb]\b/',
        // Journaux (rotation/vacuum = écriture)
        '/\bjournalctl\b[^\n]*--(vacuum|rotate)\b/',
        '/\blogrotate\s+(-f|--force)\b/',
        // Téléchargement exécuté/écrit
        '/\b(curl|wget)\b[^\n]*(\s-o\s|--output|\s-O\b|--remote-header-name|[-\|]*\|\s*(ba|z|da)?sh\b)/',
        // Transfert de fichiers
        '/\b(scp|rsync|sftp)\b/',
        // Archivage (création/extraction = écriture ; -t listage OK)
        '/\btar\b[^\n]*(\s-{1,2}[A-Za-z-]*[crux]|--[a-z-]*(extract|unpack|get))/',
        '/\b(unzip|unarchive|bsdtar\s+-x)\b/',
        // Git (écritures)
        '/\bgit\s+(push|pull|commit|merge|rebase|reset|checkout|apply|am|tag|clone|init|add|rm|mv|switch|restore|clean|gc)\b/',
        // Divers
        '/\b(chroot|nsenter|unshare)\b/',
        '/\bupdate-alternatives\s+--(set|install|remove|auto)\b/',
        '/\bmake\s+(-[\w]+\s+)*install\b/',
    ];

    /**
     * Message de blocage (format maki) : motif fautif + suite selon que
     * le mode écriture est désactivé par la configuration ou non.
     */
    public static function blockedMessage(Config $conf, string $pattern): string
    {
        $continuation = self::writeModeBlocked($conf)
            ? Lang::t('ssh.tool.blocked.suite_disabled')
            : Lang::t('ssh.tool.blocked.suite_suggest');
        return Lang::t('ssh.tool.blocked', ['motif' => $pattern, 'suite' => $continuation]);
    }

    /** Le mode écriture est-il désactivé par la configuration ? */
    public static function writeModeBlocked(Config $conf): bool
    {
        return $conf->getbool('ssh', 'block_write', false);
    }

    /**
     * La commande est-elle bloquée en mode lecture seule ?
     *
     * @return bool true = bloquée (un motif matche)
     */
    public static function isBlocked(Config $conf, string $command): bool
    {
        $command = trim($command);
        if ($command === '') {
            return true; // commande vide : refusée par sécurité
        }
        return self::blockingPattern($conf, $command) !== '';
    }

    /**
     * Motif qui a bloqué la commande (pour le message d'erreur), ou ''.
     */
    public static function blockingPattern(Config $conf, string $command): string
    {
        $command = trim($command);
        if ($command === '') {
            return Lang::t('ssh.tool.empty_command');
        }
        foreach (self::patterns($conf) as $pattern) {
            if (@preg_match($pattern, $command) === 1) {
                return $pattern;
            }
            // Motif invalide (false) : ignoré silencieusement.
        }
        return '';
    }

    /**
     * Liste effective des motifs : motifs intégrés + motifs ajoutés par
     * l'admin (config ssh.motifs_blocage_lecture, liste de chaînes).
     *
     * @return list<string>
     */
    public static function patterns(Config $conf): array
    {
        $patterns = self::DEFAULT_PATTERNS;
        foreach ($conf->getlist('ssh', 'motifs_blocage_lecture', []) as $adminPattern) {
            $adminPattern = trim((string) $adminPattern);
            if ($adminPattern !== '') {
                $patterns[] = $adminPattern;
            }
        }
        return $patterns;
    }
}
