<?php
/**
 * SshTools
 * ===============================
 * SSH tools exposed to the LLM.
 *
 *  - ssh_exec       : command on a remote server (read-only guard in read mode)
 *  - ssh_read_file  : remote file reading (always allowed)
 *  - ssh_write_file : remote file writing (read/write mode only;
 *                     absent from the catalog if ssh.block_write)
 *
 * Only the user's personal SSH key (SshKeys) is used: there is no
 * server key. Without a registered key, no SSH command is issued
 * (guidance message toward the profile).
 *
 * Modes: 'read' (read-only, default) and 'write' (read/write). The mode
 * comes from the conversation (conversations.mode), switched by the user
 * in the interface; it is passed to every chat request.
 *
 * Passphrase: if the key is protected and the cache (SshUnlock) is
 * empty, the tool notifies the client via an SSE event
 * (ssh_passphrase_required), then waits for the unlock (POST
 * /api/ssh/unlock from another worker) until the configured timeout
 * (ssh.passphrase_wait_timeout). On timeout, an explicit message is
 * returned to the LLM.
 */

declare(strict_types=1);

namespace Hermes;

class SshTools
{
    /** Read-only mode (default). */
    public const MODE_READ = 'read';
    /** Read/write mode. */
    public const MODE_WRITE = 'write';

    /** Default number of lines read (without a requested range). */
    private const READ_DEFAULT_LINES = 2000;

    /**
     * Is the mode valid? ('read' or 'write'; otherwise 'read').
     */
    public static function normalizeMode(string $mode): string
    {
        return $mode === self::MODE_WRITE ? self::MODE_WRITE : self::MODE_READ;
    }

    /**
     * SSH tool schemas (OpenAI format), filtered by mode and config.
     *
     * @param string $mode 'read' or 'write'
     * @return list<array<string,mixed>>
     */
    public static function schemas(Config $conf, string $mode): array
    {
        $schemas = [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'ssh_exec',
                    'description' => Lang::t('cat.ssh_exec.desc'),
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'host' => ['type' => 'string', 'description' => Lang::t('cat.ssh_exec.param.host')],
                            'command' => ['type' => 'string', 'description' => Lang::t('cat.ssh_exec.param.command')],
                            'user' => ['type' => 'string', 'description' => Lang::t('cat.ssh_exec.param.user')],
                            'port' => ['type' => 'integer', 'description' => Lang::t('cat.ssh_exec.param.port')],
                        ],
                        'required' => ['host', 'command'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'ssh_read_file',
                    'description' => Lang::t('cat.ssh_read_file.desc'),
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'host' => ['type' => 'string', 'description' => Lang::t('cat.ssh_read_file.param.host')],
                            'path' => ['type' => 'string', 'description' => Lang::t('cat.ssh_read_file.param.path')],
                            'start_line' => ['type' => 'integer', 'description' => Lang::t('cat.ssh_read_file.param.start_line')],
                            'end_line' => ['type' => 'integer', 'description' => Lang::t('cat.ssh_read_file.param.end_line')],
                            'user' => ['type' => 'string', 'description' => Lang::t('cat.ssh_read_file.param.user')],
                            'port' => ['type' => 'integer', 'description' => Lang::t('cat.ssh_read_file.param.port')],
                        ],
                        'required' => ['host', 'path'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'ssh_write_file',
                    'description' => Lang::t('cat.ssh_write_file.desc'),
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'host' => ['type' => 'string', 'description' => Lang::t('cat.ssh_write_file.param.host')],
                            'path' => ['type' => 'string', 'description' => Lang::t('cat.ssh_write_file.param.path')],
                            'content' => ['type' => 'string', 'description' => Lang::t('cat.ssh_write_file.param.content')],
                            'append' => ['type' => 'boolean', 'description' => Lang::t('cat.ssh_write_file.param.append')],
                            'user' => ['type' => 'string', 'description' => Lang::t('cat.ssh_write_file.param.user')],
                            'port' => ['type' => 'integer', 'description' => Lang::t('cat.ssh_write_file.param.port')],
                        ],
                        'required' => ['host', 'path', 'content'],
                    ],
                ],
            ],
        ];

        // Write mode disabled (by config or by read-only mode): the
        // write tool is not offered to the LLM.
        if ($mode !== self::MODE_WRITE || SshGuard::writeModeBlocked($conf)) {
            $schemas = array_values(array_filter(
                $schemas,
                fn (array $s): bool => (string) ($s['function']['name'] ?? '') !== 'ssh_write_file'
            ));
        }
        return $schemas;
    }

    /**
     * Executes an SSH tool call.
     *
     * @param string $toolName tool name (ssh_exec, ssh_read_file, ssh_write_file)
     * @param array<string,mixed> $args tool arguments
     * @param string $mode conversation mode ('read' or 'write')
     * @param int $userId user identifier (their personal SSH key is used)
     * @param array{notifier?: callable, tick?: callable} $ctx SSE notifier
     *        (string event, array data) and progress tick (heartbeat +
     *        stop check), used to wait for the passphrase
     * @return string text result (content of the tool message)
     */
    public static function execute(
        Config $conf,
        string $toolName,
        array $args,
        string $mode,
        int $userId,
        array $ctx = [],
    ): string {
        $mode = self::normalizeMode($mode);

        $host = trim((string) ($args['host'] ?? ''));
        if ($host === '') {
            return Lang::t('ssh.tool.param_missing', ['nom' => 'host']);
        }
        /** @var string|null $user */
        $user = trim((string) ($args['user'] ?? '')) ?: null;
        /** @var int|null $port */
        $port = isset($args['port']) ? (int) $args['port'] : null;

        // User's personal SSH key (temporary 0600 file,
        // deleted in the finally regardless of the outcome).
        $keyPath = null;

        try {
            if ($userId <= 0) {
                // None mode (no account): no personal key possible.
                return Lang::t('ssh.tool.no_account');
            }
            $creds = SshKeys::credentials($userId);
            if ($creds === null) {
                return Lang::t('ssh.tool.no_key');
            }
            [$keyPath, , $passphraseRequired] = $creds;

            switch ($toolName) {
                case 'ssh_exec':
                    $cmd = trim((string) ($args['command'] ?? ''));
                    if ($cmd === '') {
                        return Lang::t('ssh.tool.param_missing', ['nom' => 'command']);
                    }
                    // Guard: in read-only mode, command forbidden by the config.
                    if ($mode !== self::MODE_WRITE) {
                        $pattern = SshGuard::blockingPattern($conf, $cmd);
                        if ($pattern !== '') {
                            return SshGuard::blockedMessage($conf, $pattern);
                        }
                    }
                    return self::formatExec(
                        $conf, $host, $cmd, $user, $port, $keyPath,
                        // Unprotected key: '' (no askpass), NOT null — null
                        // means "passphrase wait timed out" downstream.
                        $passphraseRequired ? self::passphrase($userId, $conf, $ctx) : ''
                    );

                case 'ssh_read_file':
                    $path = trim((string) ($args['path'] ?? ''));
                    if ($path === '') {
                        return Lang::t('ssh.tool.param_missing', ['nom' => 'path']);
                    }
                    $start = isset($args['start_line']) ? max(1, (int) $args['start_line']) : 1;
                    $end = isset($args['end_line']) ? max($start, (int) $args['end_line']) : ($start + self::READ_DEFAULT_LINES - 1);
                    return self::readFile(
                        $conf, $host, $path, $start, $end, $user, $port, $keyPath,
                        // Unprotected key: '' (no askpass), NOT null — null
                        // means "passphrase wait timed out" downstream.
                        $passphraseRequired ? self::passphrase($userId, $conf, $ctx) : ''
                    );

                case 'ssh_write_file':
                    if (SshGuard::writeModeBlocked($conf)) {
                        return Lang::t('ssh.tool.write_mode_disabled');
                    }
                    if ($mode !== self::MODE_WRITE) {
                        return Lang::t('ssh.tool.readonly_refusal');
                    }
                    $path = trim((string) ($args['path'] ?? ''));
                    if ($path === '') {
                        return Lang::t('ssh.tool.param_missing', ['nom' => 'path']);
                    }
                    $content = (string) ($args['content'] ?? '');
                    $append = !empty($args['append']);
                    return self::writeFile(
                        $conf, $host, $path, $content, $append, $user, $port, $keyPath,
                        // Unprotected key: '' (no askpass), NOT null — null
                        // means "passphrase wait timed out" downstream.
                        $passphraseRequired ? self::passphrase($userId, $conf, $ctx) : ''
                    );

                default:
                    return Lang::t('ssh.tool.unknown', ['nom' => $toolName]);
            }
        } catch (RequestAbortedException $e) {
            throw $e; // client interruption: do not swallow
        } catch (\Throwable $e) {
            return Lang::t('ssh.tool.ssh_error', ['msg' => $e->getMessage()]);
        } finally {
            if ($keyPath !== null) {
                @unlink($keyPath);
            }
        }
    }

    // --- Passphrase ---------------------------------------------------------

    /**
     * Passphrase of the key: uses the optional 5-minute memory
     * (user-ticked checkbox in the unlock modal, stored encrypted and
     * reused while valid), otherwise waits for a fresh entry (SSE
     * notification ssh_passphrase_required + polling until
     * ssh.passphrase_wait_timeout). One-shot entries are consumed by
     * read(). Returns null on timeout (the caller then returns an
     * explicit message to the LLM).
     */
    private static function passphrase(int $userId, Config $conf, array $ctx): ?string
    {
        $cached = SshUnlock::read($userId);
        if ($cached !== null) {
            return $cached;
        }

        $waitTimeout = $conf->getint('ssh', 'passphrase_wait_timeout', 120);
        $notifier = $ctx['notifier'] ?? null;
        if (is_callable($notifier)) {
            $notifier('ssh_passphrase_required', [
                'message' => Lang::t('ssh.passphrase_prompt'),
                'timeout' => $waitTimeout,
            ]);
        }
        $tick = $ctx['tick'] ?? null;
        $pollTick = is_callable($tick) ? $tick : static function (): void {
            Heartbeat::tick();
        };
        return SshUnlock::wait($userId, $waitTimeout, $pollTick);
    }

    // --- Implementations ----------------------------------------------------

    private static function formatExec(
        Config $conf,
        string $host,
        string $cmd,
        ?string $user,
        ?int $port,
        string $keyPath,
        ?string $passphrase,
    ): string {
        if ($passphrase === null) {
            return Lang::t('ssh.tool.passphrase_timeout', ['delai' => $conf->getint('ssh', 'passphrase_wait_timeout', 120)]);
        }
        $result = Ssh::exec($conf, $host, $cmd, $user, $port, null, $keyPath, $passphrase);
        $lines = ['$ ' . $cmd];
        if ($result['timeout']) {
            $lines[] = Lang::t('ssh.tool.exec_timeout');
        }
        $lines[] = Lang::t('ssh.tool.exit_code', ['code' => (string) $result['exit']]);
        if ($result['stdout'] !== '') {
            $lines[] = $result['stdout'];
        }
        if ($result['stderr'] !== '') {
            $lines[] = Lang::t('ssh.tool.stderr_header');
            $lines[] = $result['stderr'];
        }
        if ($result['truncated']) {
            $lines[] = Lang::t('ssh.tool.truncated');
        }
        return self::truncate(implode("\n", $lines));
    }

    private static function readFile(
        Config $conf,
        string $host,
        string $path,
        int $start,
        int $end,
        ?string $user,
        ?int $port,
        string $keyPath,
        ?string $passphrase,
    ): string {
        if ($passphrase === null) {
            return Lang::t('ssh.tool.passphrase_timeout', ['delai' => $conf->getint('ssh', 'passphrase_wait_timeout', 120)]);
        }
        // awk with line numbers; bounded range; capped output.
        $prog = 'NR>=' . $start . ' && NR<=' . $end
            . ' {printf "%d\\t%s\\n", NR, $0; n++} n>=20000 {exit}';
        $cmd = 'awk \'' . $prog . '\' ' . Ssh::quote($path);
        $result = Ssh::exec($conf, $host, $cmd, $user, $port, null, $keyPath, $passphrase);

        $lines = ['$ ' . $cmd, Lang::t('ssh.tool.exit_code', ['code' => (string) $result['exit']])];
        if ($result['stdout'] !== '') {
            $lines[] = $result['stdout'];
        }
        if ($result['stderr'] !== '') {
            $lines[] = Lang::t('ssh.tool.stderr_header');
            $lines[] = $result['stderr'];
        }
        if ($result['exit'] === 0 && $result['stdout'] === '') {
            $lines[] = Lang::t('ssh.tool.empty_file');
        }
        if ($result['exit'] === 0 && $end - $start >= 19999) {
            $lines[] = Lang::t('ssh.tool.read_ceiling');
        }
        return self::truncate(implode("\n", $lines));
    }

    private static function writeFile(
        Config $conf,
        string $host,
        string $path,
        string $content,
        bool $append,
        ?string $user,
        ?int $port,
        string $keyPath,
        ?string $passphrase,
    ): string {
        if ($passphrase === null) {
            return Lang::t('ssh.tool.passphrase_timeout', ['delai' => $conf->getint('ssh', 'passphrase_wait_timeout', 120)]);
        }
        $dir = rtrim(dirname($path), '/') ?: '/';
        $redir = $append ? '>>' : '>';
        $cmd = 'mkdir -p ' . Ssh::quote($dir) . ' && cat ' . $redir . ' ' . Ssh::quote($path);

        // The content goes on the standard input of the remote command.
        $result = Ssh::exec($conf, $host, $cmd, $user, $port, $content, $keyPath, $passphrase);

        // Probable rights failure: retry with sudo (non
        // interactive). stdin passes through sudo → sh → cat, the
        // redirection then runs with elevated privileges.
        $effectiveUser = trim((string) ($user ?? $conf->get('ssh', 'default_user', 'root')));
        if ($result['exit'] !== 0 && $effectiveUser !== 'root') {
            $cmdSudo = 'sudo -n sh -c ' . Ssh::quote('cat ' . $redir . ' ' . Ssh::quote($path));
            $result = Ssh::exec($conf, $host, $cmdSudo, $user, $port, $content, $keyPath, $passphrase);
        }

        if ($result['exit'] !== 0) {
            $detail = trim($result['stderr'] . "\n" . $result['stdout']);
            return Lang::t('ssh.tool.write_error', [
                'detail' => $result['timeout'] ? 'timeout' : (string) $result['exit'],
                'stderr' => $detail,
            ]);
        }

        // Verification: file size after writing.
        $verification = Ssh::exec($conf, $host, 'wc -c < ' . Ssh::quote($path), $user, $port, null, $keyPath, $passphrase);
        $bytes = trim($verification['stdout']);
        return Lang::t('ssh.tool.write_ok', [
            'action' => $append ? Lang::t('ssh.tool.write_appended') : Lang::t('ssh.tool.write_replaced'),
            'path' => $path,
            'octets' => $bytes,
        ]);
    }

    /**
     * Truncates an output that is too long (head + tail) to fit in the context.
     */
    public static function truncate(string $out, int $maxBytes = 24000): string
    {
        if (strlen($out) <= $maxBytes) {
            return $out;
        }
        $head = (int) ($maxBytes * 0.6);
        $tail = $maxBytes - $head;
        $omitted = strlen($out) - $head - $tail;
        return substr($out, 0, $head)
            . "\n\n" . Lang::t('ssh.tool.truncated_notice', ['octets' => (string) $omitted]) . "\n\n"
            . substr($out, -$tail);
    }
}
