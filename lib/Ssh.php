<?php
/**
 * Ssh
 * ===============================
 * Client SSH.
 *
 * Exécute des commandes sur des machines distantes via le binaire ssh
 * (OpenSSH). Aucun shell local : les arguments sont passés en tableau
 * à proc_open (pas d'injection shell).
 *
 * Seule la clé personnelle de l'utilisateur ($keyPath, voir SshKeys)
 * est utilisée : pas de clé serveur. Sans clé, aucune commande SSH
 * n'est possible ($keyPath est obligatoire).
 *
 * Quand la clé est protégée par une passphrase, elle est fournie à ssh
 * via un script « askpass » temporaire (SSH_ASKPASS_REQUIRE=force) ;
 * BatchMode est alors retiré (il désactiverait askpass).
 *
 * known_hosts : lu depuis la config (ssh.known_hosts_path) ; un
 * chemin relatif est résolu depuis la racine de l'application.
 */

declare(strict_types=1);

namespace Hermes;

class Ssh
{
    /** Garde-fou local : hôte et utilisateur en caractères sûrs uniquement. */
    private const HOST_RE = '/^[A-Za-z0-9._-]+$/';
    private const USER_RE = '/^[A-Za-z0-9._-]+$/';

    /** Plafond dur de capture (évite la saturation RAM par du binaire). */
    private const MAX_CAPTURE_BYTES = 4 * 1024 * 1024;

    /**
     * Exécute une commande sur un hôte distant.
     *
     * @param string $host nom d'hôte ou IP (pas d'options ssh, pas d'espace)
     * @param string $command commande shell exécutée à distance
     * @param string|null $user utilisateur (sinon défaut de config)
     * @param int|null $port port ssh (sinon défaut de config)
     * @param string|null $stdin données envoyées sur l'entrée standard
     * @param string|null $keyPath chemin de la clé privée personnelle de
     *        l'utilisateur (OBLIGATOIRE — il n'y a pas de clé serveur)
     * @param string|null $passphrase passphrase de la clé personnelle (null/'' = aucune)
     * @return array{exit:int, stdout:string, stderr:string, timeout:bool, truncated:bool}
     */
    public static function exec(
        Config $conf,
        string $host,
        string $command,
        ?string $user = null,
        ?int $port = null,
        ?string $stdin = null,
        ?string $keyPath = null,
        ?string $passphrase = null,
    ): array {
        $host = trim($host);
        $user = trim((string) ($user ?? $conf->get('ssh', 'default_user', 'root')));
        $port = $port ?? $conf->getint('ssh', 'default_port', 22);
        $connectTimeout = $conf->getint('ssh', 'connect_timeout', 10);
        $cmdTimeout = $conf->getint('ssh', 'command_timeout', 120);

        if ($host === '' || preg_match(self::HOST_RE, $host) !== 1) {
            throw new \RuntimeException(Lang::t('ssh.invalid_host', ['host' => $host]));
        }
        if ($user === '' || preg_match(self::USER_RE, $user) !== 1) {
            throw new \RuntimeException(Lang::t('ssh.invalid_user', ['user' => $user]));
        }
        if ($port < 1 || $port > 65535) {
            throw new \RuntimeException(Lang::t('ssh.invalid_port', ['port' => (string) $port]));
        }

        $passphrase = (string) ($passphrase ?? '');
        // Clé personnelle de l'utilisateur (fichier temporaire 0600) :
        // seule source de clé.
        if ($keyPath === null || trim($keyPath) === '') {
            throw new \RuntimeException(Lang::t('ssh.no_key_registered'));
        }
        if (!is_file($keyPath) || !is_readable($keyPath)) {
            throw new \RuntimeException(Lang::t('ssh.key_unreadable'));
        }

        // Passphrase : script askpass temporaire + environnement complet
        // (proc_open REMPLACE l'environnement : fusion avec getenv()).
        $askpassFile = null;
        $env = null;
        if ($passphrase !== '') {
            $askpassFile = self::writeAskpass($passphrase);
            $env = self::envWithAskpass($askpassFile);
        }

        $args = [
            'timeout', '--preserve-status', '-k', '5', (string) $cmdTimeout,
            'ssh',
            '-i', $keyPath,
            '-p', (string) $port,
        ];
        if ($passphrase === '') {
            // Pas de passphrase : mode strictement non interactif.
            $args[] = '-o';
            $args[] = 'BatchMode=yes';
        } else {
            // BatchMode désactiverait askpass : retiré. Authentification
            // par clé publique uniquement (pas de prompt mot de passe possible).
            $args[] = '-o';
            $args[] = 'PreferredAuthentications=publickey';
        }
        $args[] = '-o';
        $args[] = 'ConnectTimeout=' . $connectTimeout;
        $args[] = '-o';
        $args[] = 'StrictHostKeyChecking=' . $conf->get('ssh', 'strict_host_key_checking', 'accept-new');
        $args[] = '-o';
        $args[] = 'LogLevel=ERROR';
        $knownHosts = $conf->path((string) $conf->get('ssh', 'known_hosts_path', ''));
        if ($knownHosts !== '') {
            $args[] = '-o';
            $args[] = 'UserKnownHostsFile=' . $knownHosts;
        }
        $args[] = $user . '@' . $host;
        $args[] = '--';
        $args[] = $command;

        $descriptors = [
            ['pipe', 'r'], // stdin (entrée éventuelle de la commande + fermeture)
            ['pipe', 'w'], // stdout
            ['pipe', 'w'], // stderr
        ];
        $proc = proc_open($args, $descriptors, $pipes, null, $env);
        if (!is_resource($proc)) {
            if ($askpassFile !== null) {
                @unlink($askpassFile);
            }
            throw new \RuntimeException(Lang::t('ssh.start_failed'));
        }

        try {
            if ($stdin !== null) {
                fwrite($pipes[0], $stdin);
            }
            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);

            $deadline = microtime(true) + $cmdTimeout + 20;
            $stdout = '';
            $stderr = '';
            $timedOut = false;
            $truncated = false;

            while (true) {
                $read = [$pipes[1], $pipes[2]];
                $write = $except = null;
                $sec = 0;
                $usec = 200000; // pas de 200 ms : heartbeat + vérification d'arrêt
                $ready = @stream_select($read, $write, $except, $sec, $usec);

                if ($ready !== false) {
                    foreach ($read as $stream) {
                        $chunk = fread($stream, 16384);
                        $isOut = $stream === $pipes[1];
                        if ($chunk === '' || $chunk === false) {
                            if (feof($stream)) {
                                $read = array_values(array_diff($read, [$stream]));
                            }
                            continue;
                        }
                        if ($isOut) {
                            if (strlen($stdout) < self::MAX_CAPTURE_BYTES) {
                                $stdout .= $chunk;
                                if (strlen($stdout) > self::MAX_CAPTURE_BYTES) {
                                    $stdout = substr($stdout, 0, self::MAX_CAPTURE_BYTES);
                                    $truncated = true;
                                }
                            } else {
                                $truncated = true;
                            }
                        } elseif (strlen($stderr) < self::MAX_CAPTURE_BYTES) {
                            $stderr .= $chunk;
                        }
                    }
                }

                $eofOut = feof($pipes[1]);
                $eofErr = feof($pipes[2]);
                if ($eofOut && $eofErr) {
                    break;
                }
                if ($truncated && ($eofOut || $eofErr)) {
                    break;
                }
                if (microtime(true) > $deadline) {
                    $timedOut = true;
                    proc_terminate($proc, 9);
                    break;
                }
                Heartbeat::tick();
            }
        } finally {
            @fclose($pipes[1]);
            @fclose($pipes[2]);
            $exit = proc_close($proc);
            if ($askpassFile !== null) {
                @unlink($askpassFile);
            }
        }

        // timeout(1) renvoie 124 quand la commande a été tuée ;
        // --preserve-status renvoie sinon le code de ssh. Un code négatif
        // = signal (kill local).
        if ($exit < 0) {
            $timedOut = true;
        }
        if ($exit === 124 && !$timedOut) {
            $timedOut = true;
        }

        return [
            'exit' => $exit,
            'stdout' => $stdout,
            'stderr' => $stderr,
            'timeout' => $timedOut,
            'truncated' => $truncated,
        ];
    }

    /**
     * Écrit un script « askpass » temporaire (0700) qui affiche la
     * passphrase fournie : ssh et ssh-keygen l'utilisent pour une saisie
     * non interactive (SSH_ASKPASS_REQUIRE=force). L'appelant doit
     * supprimer le fichier.
     */
    public static function writeAskpass(string $passphrase): string
    {
        $dir = HERMES_DATA_DIR . '/ssh';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $script = tempnam($dir, 'askpass_');
        if ($script === false) {
            throw new \RuntimeException(Lang::t('ssh.askpass_failed'));
        }
        // Format guillemeté : sans lui, le shell retirerait l'antislash
        // de « \n » et printf afficherait un « n » littéral.
        file_put_contents($script, "#!/bin/sh\nprintf '%s\\n' " . self::quote($passphrase) . "\n");
        chmod($script, 0700);
        return $script;
    }

    /**
     * Environnement complet + variables askpass. proc_open REMPLACE
     * l'environnement quand un tableau est fourni : on fusionne avec
     * l'environnement courant (getenv()).
     *
     * @return array<string,string>
     */
    public static function envWithAskpass(string $script): array
    {
        $env = [];
        foreach (getenv() as $key => $value) {
            $env[(string) $key] = (string) $value;
        }
        $env['SSH_ASKPASS'] = $script;
        $env['SSH_ASKPASS_REQUIRE'] = 'force';
        if (($env['DISPLAY'] ?? '') === '') {
            $env['DISPLAY'] = ':0';
        }
        return $env;
    }

    /**
     * Échappe une valeur pour l'interpolation dans une commande shell
     * distante (guillemets simples, apostrophes internes échappées).
     */
    public static function quote(string $s): string
    {
        return "'" . str_replace("'", "'\\''", $s) . "'";
    }
}
