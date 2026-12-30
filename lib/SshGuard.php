<?php
/**
 * SshGuard
 * ===============================
 * "Read-only" guard for SSH commands.
 *
 * In read-only mode, the requested command is compared against a
 * list of PCRE patterns: BUILT-IN patterns below (faithful port of
 * maki, deliberately conservative list — a false positive will block
 * a harmless command; better to switch to read/write than to break a
 * machine) + patterns ADDED by the admin through the config
 * ssh.motifs_blocage_lecture (editable through the admin UI).
 *
 * Built-in patterns cannot be removed: minimal isolation is
 * guaranteed even with an old config without a ssh section.
 *
 * Accepted limitations (documented for the admin):
 *  - this is a guard AGAINST ACCIDENTS, not a sandbox: a determined
 *    user can bypass a pattern list (obfuscation, encoding...). The
 *    real isolation comes from the remote account (user without
 *    rights, restricted sudo) and the SSH key registered by the user;
 *  - a malformed pattern is ignored (no crash).
 */

declare(strict_types=1);

namespace Hermes;

class SshGuard
{
    /**
     * Default patterns (port of maki: guard.readonly_blocked_patterns).
     * Everything that writes, deletes, moves, installs, restarts,
     * changes permissions, accounts, network, disks, containers.
     *
     * @var list<string>
     */
    public const DEFAULT_PATTERNS = [
        // Deletion / move / copy / overwrite
        '/\b(rm|rmdir|mv|cp|dd|shred|wipe|wipefs|unlink)\b/',
        '/\btee\b/',
        '/\b(truncate|touch|ln|mkdir)\b/',
        // Redirections to a file: excludes comparisons (>=, =>),
        // descriptor duplications (>&2) and /dev/null.
        '/>{1,2}(?![=&])\s*(?!\/dev\/null\b)\S/',
        // In-place editing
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
        // Containers (write verbs) — docker|podman|nerdctl
        '/\b(docker|podman|nerdctl)\s+(run|exec|restart|stop|start|rm|pull|build|create|kill|update|pause|unpause|cp|import|load|commit|tag|push|volume|network\s+(create|rm|connect|disconnect))\b/',
        '/\b(docker|podman|nerdctl)\s+compose\s+(up|down|restart|start|stop|create|rm|pull|build|run|exec)\b/',
        // Kubernetes
        '/\bkubectl\s+(apply|delete|create|patch|replace|edit|run|expose|scale|rollout|label|annotate|cordon|uncordon|drain|taint|set|cp|copy)\b/',
        // Package management
        '/\b(apt|apt-get|yum|dnf|zypper|pacman)\s+(install|remove|purge|update|upgrade|dist-upgrade|autoremove|clean)\b/',
        '/\b(npm|pnpm|yarn|pip|pip3|composer|gem|cargo)\s+(install|i|add|update|upgrade|uninstall|remove)\b/',
        // Processes
        '/\b(kill|pkill|killall)\s/',
        // Permissions / ownership / SELinux
        '/\b(chmod|chown|chattr|setfacl|setenforce|restorecon)\b/',
        // Accounts / groups ("passwd" as a command, not inside a path
        // like /etc/passwd — reading that file is allowed).
        '/\b(useradd|userdel|usermod|groupadd|groupdel|groupmod|adduser|deluser|addgroup|chage)\b|(^|[|;&]\s*)passwd\s/',
        // Network / firewall
        '/\b(iptables|ip6tables|nft|ufw|firewall-cmd)\b/',
        '/\bip\s+(link|addr|route|rule|neigh)\b[^\n]*\b(set|add|del|delete|change|replace|append|flush)\b/',
        '/\bethtool\s+-[sGK]/',
        '/\b(ifconfig|ifup|ifdown)\s+\S+/',
        // Disk / mounting ("format" is only blocked as a command, not
        // inside a --format option).
        '/\b(mkfs(\.\w+)?|fdisk|sfdisk|parted|mount|umount|swapoff|swapon|losetup|lvreduce|lvremove|vgreduce|pvremove)\b|(^|[|;&]\s*)format\s/',
        // Kernel
        '/\b(modprobe|rmmod|insmod|sysctl\s+(-w|--write))\b/',
        // Scheduled tasks
        '/\bcrontab\s+(-e|-r)\b/',
        '/\|\s*crontab\b/',
        '/\bat\s+-[fmtrb]\b/',
        // Logs (rotation/vacuum = writing)
        '/\bjournalctl\b[^\n]*--(vacuum|rotate)\b/',
        '/\blogrotate\s+(-f|--force)\b/',
        // Download executed/written
        '/\b(curl|wget)\b[^\n]*(\s-o\s|--output|\s-O\b|--remote-header-name|[-\|]*\|\s*(ba|z|da)?sh\b)/',
        // File transfer
        '/\b(scp|rsync|sftp)\b/',
        // Archiving (creation/extraction = writing; -t listing OK)
        '/\btar\b[^\n]*(\s-{1,2}[A-Za-z-]*[crux]|--[a-z-]*(extract|unpack|get))/',
        '/\b(unzip|unarchive|bsdtar\s+-x)\b/',
        // Git (writes)
        '/\bgit\s+(push|pull|commit|merge|rebase|reset|checkout|apply|am|tag|clone|init|add|rm|mv|switch|restore|clean|gc)\b/',
        // Misc
        '/\b(chroot|nsenter|unshare)\b/',
        '/\bupdate-alternatives\s+--(set|install|remove|auto)\b/',
        '/\bmake\s+(-[\w]+\s+)*install\b/',
    ];

    /**
     * Blocking message (maki format): offending pattern + continuation
     * depending on whether the write mode is disabled by the
     * configuration or not.
     */
    public static function blockedMessage(Config $conf, string $pattern): string
    {
        $continuation = self::writeModeBlocked($conf)
            ? Lang::t('ssh.tool.blocked.suite_disabled')
            : Lang::t('ssh.tool.blocked.suite_suggest');
        return Lang::t('ssh.tool.blocked', ['motif' => $pattern, 'suite' => $continuation]);
    }

    /** Is the write mode disabled by the configuration? */
    public static function writeModeBlocked(Config $conf): bool
    {
        return $conf->getbool('ssh', 'block_write', false);
    }

    /**
     * Is the command blocked in read-only mode?
     *
     * @return bool true = blocked (a pattern matches)
     */
    public static function isBlocked(Config $conf, string $command): bool
    {
        $command = trim($command);
        if ($command === '') {
            return true; // empty command: refused for security
        }
        return self::blockingPattern($conf, $command) !== '';
    }

    /**
     * Pattern that blocked the command (for the error message), or ''.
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
            // Invalid pattern (false): silently ignored.
        }
        return '';
    }

    /**
     * Effective pattern list: built-in patterns + patterns added by
     * the admin (config ssh.motifs_blocage_lecture, list of strings).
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
