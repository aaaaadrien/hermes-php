<?php
/**
 * Ssh
 * ===============================
 * SSH client.
 *
 * Runs commands on remote machines through the ssh binary
 * (OpenSSH). No local shell: arguments are passed as an array
 * to proc_open (no shell injection).
 *
 * Two authentication modes:
 *  - the user's personal key ($keyPath, see SshKeys): the only
 *    key source (no server key);
 *  - remote password ($passwordAuth): username + password entered
 *    in the unlock modal, handed to ssh through the same askpass
 *    mechanism; public-key authentication is disabled on the ssh
 *    side (PubkeyAuthentication=no).
 *
 * When the key is protected by a passphrase (or in password
 * mode), the secret is handed to ssh through a temporary "askpass"
 * script (SSH_ASKPASS_REQUIRE=force); BatchMode is then removed
 * (it would disable askpass).
 *
 * known_hosts: read from the config (ssh.known_hosts_path); a
 * relative path is resolved from the application root.
 */

declare(strict_types=1);

namespace Hermes;

class Ssh
{
    /** Local guard: host and user must use safe characters only. */
    private const HOST_RE = '/^[A-Za-z0-9._-]+$/';
    private const USER_RE = '/^[A-Za-z0-9._-]+$/';

    /** Hard capture cap (avoids RAM saturation by binary output). */
    private const MAX_CAPTURE_BYTES = 4 * 1024 * 1024;

    /**
     * Runs a command on a remote host.
     *
     * @param string $host hostname or IP (no ssh options, no spaces)
     * @param string $command shell command run remotely
     * @param string|null $user user (otherwise the config default)
     * @param int|null $port ssh port (otherwise the config default)
     * @param string|null $stdin data sent to the standard input
     * @param string|null $keyPath path of the user's personal private
     *        key (REQUIRED in key mode — ignored in password mode)
     * @param string|null $passphrase secret handed to askpass: personal
     *        key passphrase, or remote password in $passwordAuth mode
     *        (null/'' = none)
     * @param bool|null $passwordAuth true: remote password authentication
     *        (no key, askpass = password)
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
        ?bool $passwordAuth = null,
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
        $passwordAuth = $passwordAuth === true;

        if ($passwordAuth) {
            // Password mode: no key file, askpass transports the
            // remote password.
            if ($passphrase === '') {
                throw new \RuntimeException(Lang::t('ssh.password_required'));
            }
        } else {
            // User's personal key (temporary 0600 file): the only key
            // source.
            if ($keyPath === null || trim($keyPath) === '') {
                throw new \RuntimeException(Lang::t('ssh.no_key_registered'));
            }
            if (!is_file($keyPath) || !is_readable($keyPath)) {
                throw new \RuntimeException(Lang::t('ssh.key_unreadable'));
            }
        }

        // Passphrase / password: temporary askpass script + full
        // environment (proc_open REPLACES the environment: merge with
        // getenv()).
        $askpassFile = null;
        $env = null;
        if ($passphrase !== '') {
            $askpassFile = self::writeAskpass($passphrase);
            $env = self::envWithAskpass($askpassFile);
        }

        $args = [
            'timeout', '--preserve-status', '-k', '5', (string) $cmdTimeout,
            'ssh',
        ];
        if (!$passwordAuth) {
            $args[] = '-i';
            $args[] = $keyPath;
        }
        $args[] = '-p';
        $args[] = (string) $port;

        if ($passwordAuth) {
            // Password authentication: askpass answers the "password:"
            // prompts; public-key authentication is disabled (the
            // personal key / agent must not be tried).
            // NumberOfPasswordPrompts=1: a wrong password must NOT be
            // retried internally (the bounded attempt loop belongs to
            // the caller).
            $args[] = '-o';
            $args[] = 'PubkeyAuthentication=no';
            $args[] = '-o';
            $args[] = 'PreferredAuthentications=password,keyboard-interactive';
            $args[] = '-o';
            $args[] = 'NumberOfPasswordPrompts=1';
        } elseif ($passphrase === '') {
            // No passphrase: strictly non-interactive mode.
            $args[] = '-o';
            $args[] = 'BatchMode=yes';
        } else {
            // BatchMode would disable askpass: removed. Public-key
            // authentication only (no password prompt possible).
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
            ['pipe', 'r'], // stdin (possible command input + close)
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
                $usec = 200000; // 200 ms step: heartbeat + stop check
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

        // timeout(1) returns 124 when the command was killed;
        // --preserve-status otherwise returns ssh's own code. A negative
        // code = signal (local kill).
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
     * Writes a temporary "askpass" script (0700) that prints the given
     * passphrase: ssh and ssh-keygen use it for non-interactive input
     * (SSH_ASKPASS_REQUIRE=force). The caller must delete the file.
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
        // Quoted format: without it the shell would strip the backslash
        // from "\n" and printf would print a literal "n".
        file_put_contents($script, "#!/bin/sh\nprintf '%s\\n' " . self::quote($passphrase) . "\n");
        chmod($script, 0700);
        return $script;
    }

    /**
     * Full environment + askpass variables. proc_open REPLACES the
     * environment when an array is given: merge with the current
     * environment (getenv()).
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
     * Username accepted by exec() (same guard as the ssh invocation).
     */
    public static function isValidUser(string $user): bool
    {
        return preg_match(self::USER_RE, trim($user)) === 1;
    }

    /**
     * Escapes a value for interpolation in a remote shell command
     * (single quotes, internal apostrophes escaped).
     */
    public static function quote(string $s): string
    {
        return "'" . str_replace("'", "'\\''", $s) . "'";
    }
}
