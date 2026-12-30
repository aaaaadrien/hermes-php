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
 * Authentication — two methods, both relayed through the same unlock
 * modal (see SshUnlock / SshPassword):
 *  - the user's personal SSH key (SshKeys): there is no server key.
 *    A protected key waits for its passphrase (SSE
 *    ssh_passphrase_required + POST /api/ssh/unlock from another
 *    worker), until ssh.passphrase_wait_timeout;
 *  - remote username + password (config ssh.password_allowed):
 *    a second tab in the modal, and an automatic re-ask when the
 *    server rejects the key ("Permission denied", bounded retries).
 *    Without a registered key, the password flow starts directly.
 *
 * Modes: 'read' (read-only, default) and 'write' (read/write). The mode
 * comes from the conversation (conversations.mode), switched by the user
 * in the interface; it is passed to every chat request.
 *
 * On credential timeout, an explicit message is returned to the LLM.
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
     * Maximum number of password-mode attempts when the server rejects
     * the authentication. After the personal key is refused ("Permission
     * denied"), the user is asked at most twice (a remembered password
     * silently retried also counts as one attempt).
     */
    private const MAX_PASSWORD_ATTEMPTS = 2;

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

        $passwordAllowed = $conf->getbool('ssh', 'password_allowed', true);

        // User's personal SSH key (temporary 0600 file,
        // deleted in the finally regardless of the outcome).
        $keyPath = null;

        try {
            if ($userId <= 0) {
                // None mode (no account): no personal key possible.
                return Lang::t('ssh.tool.no_account');
            }
            $creds = SshKeys::credentials($userId);
            $passphraseRequired = $creds !== null && (bool) $creds[2];
            $keyPath = $creds[0] ?? null;
            if ($keyPath === null && !$passwordAllowed) {
                return Lang::t('ssh.tool.no_key');
            }

            // Tool-specific validation and read-only guards: BEFORE any
            // credential wait (a blocked command must never open the modal).
            $guardError = self::validateAndGuard($conf, $toolName, $args, $mode);
            if ($guardError !== null) {
                return $guardError;
            }

            // --- Authentication loop (bounded password fallback) --------
            // flow: 'key' (personal key + optional passphrase) or
            // 'password' (remote username + password). A "Permission
            // denied" from the server switches the flow to 'password'
            // (unless disabled by config or attempts exhausted).
            $flow = $keyPath !== null ? 'key' : 'password';
            $defaultUser = (string) ($user ?? $conf->get('ssh', 'default_user', 'root'));
            // Effective port (same resolution as Ssh::exec): identifies
            // the endpoint with host+user for the password memory.
            $effPort = $port ?? $conf->getint('ssh', 'default_port', 22);
            $passwordAttempts = 0;

            while (true) {
                $cred = self::resolveCredential($conf, $userId, $ctx, $flow, $passphraseRequired, $defaultUser, $host, $effPort);
                if ($cred === null) {
                    $delai = $conf->getint('ssh', 'passphrase_wait_timeout', 120);
                    return $flow === 'key'
                        ? Lang::t('ssh.tool.passphrase_timeout', ['delai' => $delai])
                        : Lang::t('ssh.tool.password_timeout', ['delai' => $delai]);
                }
                // The resolved credential also tells the flow: the user
                // may have switched tabs in the modal (key ↔ password).
                $flow = $cred['kind'] === 'password' ? 'password' : 'key';

                $toolResult = self::runTool($conf, $toolName, $args, $cred, $keyPath, $host, $user, $port);
                $text = $toolResult['text'];
                $denied = $toolResult['denied'];

                if (!$denied || !$passwordAllowed) {
                    return $text;
                }

                if ($flow === 'password') {
                    // The submitted password was rejected: forget a
                    // remembered one (proven wrong — it must not be
                    // silently retried), count the attempt and ask again
                    // while attempts remain.
                    SshPassword::purge($userId);
                    $passwordAttempts++;
                    if ($passwordAttempts >= self::MAX_PASSWORD_ATTEMPTS) {
                        return Lang::t('ssh.tool.auth_failed', [
                            'host' => $host,
                            'tentatives' => (string) $passwordAttempts,
                        ]);
                    }
                    continue;
                }

                // Personal key rejected by the server: switch to the
                // password flow (no attempt consumed yet).
                $flow = 'password';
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

    // --- Credentials ----------------------------------------------------------

    /**
     * Resolves the credential for the current attempt: personal key
     * passphrase, or remote username + password.
     *
     * Fast paths (no modal): unprotected key (''), then any deposited
     * credential matching the current flow AND the current endpoint
     * (host + port + username — see readMemory()). A remembered password
     * is reused silently for the SAME endpoint only: the user ticked
     * "remember" for it on an earlier call, exactly like a remembered
     * passphrase in the key flow.
     * Otherwise notifies the client via SSE (ssh_passphrase_required
     * or ssh_password_required, the latter carrying host/port/username
     * so the modal can echo the endpoint back on deposit) and polls both
     * relay tables until one is deposited or ssh.passphrase_wait_timeout
     * expires. A deposit made since the wait began wins even when
     * remembered (the user is answering the CURRENT call — explicit tab
     * choice); a credential remembered by an earlier call never hijacks
     * the wait (readMemory filters on deposited_at).
     *
     * @param string $flow 'key' or 'password' (desired flow)
     * @param int $port effective remote port (endpoint key + event)
     * @return array{kind: 'passphrase'|'password', secret: string, username: string}|null
     *         null on timeout (the caller then returns an explicit message)
     */
    private static function resolveCredential(
        Config $conf,
        int $userId,
        array $ctx,
        string $flow,
        bool $passphraseRequired,
        string $defaultUser,
        string $host,
        int $port,
    ): ?array {
        if ($flow === 'key' && !$passphraseRequired) {
            // Unprotected key: '' (no askpass), nothing to wait for.
            return ['kind' => 'passphrase', 'secret' => '', 'username' => ''];
        }

        $cached = self::readMemory($userId, $flow, null, $host, $port, $defaultUser);
        if ($cached !== null) {
            return $cached;
        }

        $waitTimeout = $conf->getint('ssh', 'passphrase_wait_timeout', 120);
        $notifier = $ctx['notifier'] ?? null;
        if (is_callable($notifier)) {
            if ($flow === 'key') {
                $notifier('ssh_passphrase_required', [
                    'message' => Lang::t('ssh.passphrase_prompt'),
                    'timeout' => $waitTimeout,
                    // Endpoint of the call: if the user switches to the
                    // "password" tab, the submission must be able to echo
                    // host/port/user back to bind the memory.
                    'username' => $defaultUser,
                    'host' => $host,
                    'port' => $port,
                ]);
            } else {
                $notifier('ssh_password_required', [
                    'message' => Lang::t('ssh.password_prompt', ['host' => $host]),
                    'timeout' => $waitTimeout,
                    'username' => $defaultUser,
                    'host' => $host,
                    'port' => $port,
                ]);
            }
        }
        $tick = $ctx['tick'] ?? null;
        $pollTick = is_callable($tick) ? $tick : static function (): void {
            Heartbeat::tick();
        };
        // Microseconds: distinguishes a deposit made during the current
        // wait from a memory of an earlier call (same second).
        $waitStart = (int) floor(microtime(true) * 1000000);
        $deadline = microtime(true) + max(1, $waitTimeout);
        while (microtime(true) < $deadline) {
            // Deposit during the wait: the user is answering the modal.
            // A deposit made after the wait began counts even when
            // remembered (explicit tab choice for THIS call); a
            // credential remembered by an earlier call never diverts the
            // flow (deposited_at filtering in readMemory).
            $cred = self::readMemory($userId, $flow, $waitStart, $host, $port, $defaultUser);
            if ($cred !== null) {
                return $cred;
            }
            $pollTick();       // heartbeat + stop check
            usleep(500000);    // 500 ms
        }
        return null;
    }

    /**
     * Reads a deposited credential matching the current flow AND the
     * current endpoint (host + port + username):
     *  - flow 'key':      any passphrase (remembered or one-shot), or a
     *                     password — one-shot deposited before the modal
     *                     (explicit tab choice for THIS call), or
     *                     REMEMBERED for this exact endpoint (the user
     *                     ticked "remember" on an earlier call: the same
     *                     silent reuse as a remembered passphrase), or
     *                     deposited since $waitStart while the modal is
     *                     waiting;
     *  - flow 'password': any password remembered/one-shot for this
     *                     endpoint, or a passphrase — one-shot before the
     *                     modal (explicit switch back to the key tab), or
     *                     deposited since $waitStart while the modal is
     *                     waiting.
     * A credential is NEVER considered for an endpoint other than the
     * one it was submitted for: a password remembered for host A must
     * not hijack host B (not even in the key flow). While the modal is
     * waiting ($waitStart !== null), a submission made since the wait
     * began wins even when remembered: the user is answering the CURRENT
     * call, their tab choice is explicit; a credential remembered by an
     * earlier call (deposited before $waitStart) still never hijacks the
     * wait — the cross-kind read is filtered on deposited_at.
     *
     * @param int|null $waitStart wait-start timestamp (unix,
     *                            MICROSECONDS); null if no modal is
     *                            waiting
     * @param string $host remote host of the current call (endpoint key)
     * @param int $port effective port of the current call (endpoint key)
     * @param string $username target remote user (endpoint key)
     * @return array{kind: 'passphrase'|'password', secret: string, username: string}|null
     */
    private static function readMemory(int $userId, string $flow, ?int $waitStart = null, string $host = '', int $port = 0, string $username = ''): ?array
    {
        if ($flow === 'key') {
            $pass = SshUnlock::read($userId);
            if ($pass !== null) {
                return ['kind' => 'passphrase', 'secret' => $pass, 'username' => ''];
            }
            $pw = $waitStart !== null
                ? SshPassword::readDepositedSince($userId, $waitStart, $host, $port)
                : SshPassword::readOneShotFor($userId, $host, $port, $username);
            if ($pw === null && $waitStart === null) {
                // EXPLICIT memory of the user for THIS endpoint
                // ("remember 5 minutes" ticked on an earlier call):
                // silent reuse, like a remembered passphrase. The read
                // is scoped to the endpoint: a memory from another
                // host/port/user never diverts this flow.
                $pw = SshPassword::readRememberedFor($userId, $host, $port, $username);
            }
            if ($pw !== null) {
                return ['kind' => 'password', 'secret' => $pw['password'], 'username' => $pw['username']];
            }
            return null;
        }
        $pw = $waitStart === null
            ? SshPassword::readFor($userId, $host, $port, $username)
            : SshPassword::readDepositedSince($userId, $waitStart, $host, $port);
        if ($pw !== null) {
            return ['kind' => 'password', 'secret' => $pw['password'], 'username' => $pw['username']];
        }
        $pass = $waitStart !== null
            ? SshUnlock::readDepositedSince($userId, $waitStart)
            : SshUnlock::readOneShot($userId);
        if ($pass !== null) {
            return ['kind' => 'passphrase', 'secret' => $pass, 'username' => ''];
        }
        return null;
    }

    // --- Dispatch -------------------------------------------------------------

    /**
     * Tool-specific validation and read-only guards, executed BEFORE
     * any credential wait (a blocked command must never trigger the
     * unlock modal).
     *
     * @return string|null error message for the LLM, or null if OK
     */
    private static function validateAndGuard(Config $conf, string $toolName, array $args, string $mode): ?string
    {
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
                return null;

            case 'ssh_read_file':
                $path = trim((string) ($args['path'] ?? ''));
                if ($path === '') {
                    return Lang::t('ssh.tool.param_missing', ['nom' => 'path']);
                }
                return null;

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
                return null;

            default:
                return Lang::t('ssh.tool.unknown', ['nom' => $toolName]);
        }
    }

    /**
     * Runs the requested operation with the resolved credential.
     *
     * @param array{kind: string, secret: string, username: string} $cred
     * @return array{text: string, denied: bool} denied = the server
     *         rejected the authentication (key not accepted, or wrong
     *         password) — see isPermissionDenied()
     */
    private static function runTool(
        Config $conf,
        string $toolName,
        array $args,
        array $cred,
        ?string $keyPath,
        string $host,
        ?string $user,
        ?int $port,
    ): array {
        $passwordAuth = ($cred['kind'] === 'password');
        // In password mode the credential username wins over the tool
        // argument, and no key file is passed to ssh.
        $runUser = $passwordAuth ? $cred['username'] : $user;
        $runKey = $passwordAuth ? null : $keyPath;

        switch ($toolName) {
            case 'ssh_exec':
                $cmd = trim((string) ($args['command'] ?? ''));
                return self::formatExec($conf, $host, $cmd, $runUser, $port, $runKey, $cred['secret'], $passwordAuth);

            case 'ssh_read_file':
                $path = trim((string) ($args['path'] ?? ''));
                $start = isset($args['start_line']) ? max(1, (int) $args['start_line']) : 1;
                $end = isset($args['end_line']) ? max($start, (int) $args['end_line']) : ($start + self::READ_DEFAULT_LINES - 1);
                return self::readFile($conf, $host, $path, $start, $end, $runUser, $port, $runKey, $cred['secret'], $passwordAuth);

            case 'ssh_write_file':
                $path = trim((string) ($args['path'] ?? ''));
                $content = (string) ($args['content'] ?? '');
                $append = !empty($args['append']);
                return self::writeFile($conf, $host, $path, $content, $append, $runUser, $port, $runKey, $cred['secret'], $passwordAuth);

            default:
                return ['text' => Lang::t('ssh.tool.unknown', ['nom' => $toolName]), 'denied' => false];
        }
    }

    /**
     * Detects an authentication rejection by the server: exit 255 with
     * "Permission denied" in stderr (personal key not accepted, or wrong
     * password). Network failures (connection refused, timeout) are NOT
     * authentication failures: no credential re-ask in that case.
     *
     * @param array{exit:int, stderr:string, timeout:bool, ...} $result
     */
    public static function isPermissionDenied(array $result): bool
    {
        return $result['exit'] === 255
            && empty($result['timeout'])
            && stripos($result['stderr'], 'Permission denied') !== false;
    }

    // --- Implementations ----------------------------------------------------

    /**
     * @return array{text: string, denied: bool}
     */
    private static function formatExec(
        Config $conf,
        string $host,
        string $cmd,
        ?string $user,
        ?int $port,
        ?string $keyPath,
        ?string $secret,
        bool $passwordAuth,
    ): array {
        $result = Ssh::exec($conf, $host, $cmd, $user, $port, null, $keyPath, $secret, $passwordAuth);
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
        return [
            'text' => self::truncate(implode("\n", $lines)),
            'denied' => self::isPermissionDenied($result),
        ];
    }

    /**
     * @return array{text: string, denied: bool}
     */
    private static function readFile(
        Config $conf,
        string $host,
        string $path,
        int $start,
        int $end,
        ?string $user,
        ?int $port,
        ?string $keyPath,
        ?string $secret,
        bool $passwordAuth,
    ): array {
        // awk with line numbers; bounded range; capped output.
        $prog = 'NR>=' . $start . ' && NR<=' . $end
            . ' {printf "%d\\t%s\\n", NR, $0; n++} n>=20000 {exit}';
        $cmd = 'awk \'' . $prog . '\' ' . Ssh::quote($path);
        $result = Ssh::exec($conf, $host, $cmd, $user, $port, null, $keyPath, $secret, $passwordAuth);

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
        return [
            'text' => self::truncate(implode("\n", $lines)),
            'denied' => self::isPermissionDenied($result),
        ];
    }

    /**
     * @return array{text: string, denied: bool}
     */
    private static function writeFile(
        Config $conf,
        string $host,
        string $path,
        string $content,
        bool $append,
        ?string $user,
        ?int $port,
        ?string $keyPath,
        ?string $secret,
        bool $passwordAuth,
    ): array {
        $dir = rtrim(dirname($path), '/') ?: '/';
        $redir = $append ? '>>' : '>';
        $cmd = 'mkdir -p ' . Ssh::quote($dir) . ' && cat ' . $redir . ' ' . Ssh::quote($path);

        // The content goes on the standard input of the remote command.
        $result = Ssh::exec($conf, $host, $cmd, $user, $port, $content, $keyPath, $secret, $passwordAuth);
        if (self::isPermissionDenied($result)) {
            // Authentication rejected: no point retrying with sudo.
            $detail = trim($result['stderr'] . "\n" . $result['stdout']);
            return [
                'text' => Lang::t('ssh.tool.write_error', [
                    'detail' => (string) $result['exit'],
                    'stderr' => $detail,
                ]),
                'denied' => true,
            ];
        }

        // Probable rights failure: retry with sudo (non
        // interactive). stdin passes through sudo → sh → cat, the
        // redirection then runs with elevated privileges.
        $effectiveUser = trim((string) ($user ?? $conf->get('ssh', 'default_user', 'root')));
        if ($result['exit'] !== 0 && $effectiveUser !== 'root') {
            $cmdSudo = 'sudo -n sh -c ' . Ssh::quote('cat ' . $redir . ' ' . Ssh::quote($path));
            $result = Ssh::exec($conf, $host, $cmdSudo, $user, $port, $content, $keyPath, $secret, $passwordAuth);
        }

        if ($result['exit'] !== 0) {
            $detail = trim($result['stderr'] . "\n" . $result['stdout']);
            return [
                'text' => Lang::t('ssh.tool.write_error', [
                    'detail' => $result['timeout'] ? 'timeout' : (string) $result['exit'],
                    'stderr' => $detail,
                ]),
                'denied' => false,
            ];
        }

        // Verification: file size after writing.
        $verification = Ssh::exec($conf, $host, 'wc -c < ' . Ssh::quote($path), $user, $port, null, $keyPath, $secret, $passwordAuth);
        $bytes = trim($verification['stdout']);
        return [
            'text' => Lang::t('ssh.tool.write_ok', [
                'action' => $append ? Lang::t('ssh.tool.write_appended') : Lang::t('ssh.tool.write_replaced'),
                'path' => $path,
                'octets' => $bytes,
            ]),
            'denied' => false,
        ];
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
