<?php
/**
 * Front controller
 * ================================
 * Single entry point: serves the API (JSON + SSE), the OIDC callback and the SPA.
 *
 * Works with `php -S 0.0.0.0:8501 index.php` (dev mode) and behind
 * Apache in production (see .htaccess).
 */

declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';

use Hermes\Auth;
use Hermes\Oidc;
use Hermes\OidcException;
use Hermes\Database;
use Hermes\Heartbeat;
use Hermes\Amphores;
use Hermes\Conversations;
use Hermes\Shares;
use Hermes\Llm;
use Hermes\Lang;
use Hermes\RequestAbortedException;
use Hermes\RateLimiter;
use Hermes\Upload;
use Hermes\UploadChunks;
use Hermes\Tools;
use Hermes\Config;
use Hermes\Ssh;
use Hermes\SshGuard;
use Hermes\SshKeys;
use Hermes\SshPassword;
use Hermes\SshTools;
use Hermes\SshUnlock;

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/** One config per request. */
function getHermesConfig(): Config
{
    static $conf = null;
    if ($conf === null) {
        $conf = new Config();
    }
    return $conf;
}

/** Sends a JSON response and terminates. */
function json_out(mixed $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Sends a JSON error and terminates. */
function json_err(string $message, int $code = 400): never
{
    json_out(['erreur' => $message], $code);
}

/** Reads the JSON body of the request. */
function readJson(): array
{
    $raw = (string) file_get_contents('php://input');
    $dec = json_decode($raw, true);
    return is_array($dec) ? $dec : [];
}

/**
 * Security headers applied to every response (HTML, JSON, SSE, files).
 * The CSP allows inline styles only because the SPA injects style="…"
 * attributes via innerHTML; no inline scripts are used.
 */
function securityHeaders(): void
{
    header(
        'Content-Security-Policy: '
        . "default-src 'self'; script-src 'self'; "
        . "style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; "
        . 'media-src \'self\' blob:; connect-src \'self\'; '
        . "base-uri 'self'; form-action 'self'; frame-ancestors 'none'"
    );
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(self), geolocation=()');
}

/** Configured authentication mode (none / userpass). */
function authMode(Config $conf): string
{
    return strtolower($conf->get('auth', 'authentification', 'none'));
}

/** Conversation persistence active only in userpass mode. */
function persistenceActive(Config $conf): bool
{
    return authMode($conf) === 'userpass';
}

/**
 * Current user. In userpass mode, authentication is required
 * (401 otherwise). In none mode, returns null (anonymous).
 */
function userIfRequired(Config $conf): ?array
{
    if (!persistenceActive($conf)) {
        return null;
    }
    $u = Auth::currentUser();
    return $u ?? null;
}

/** Current user + admin (401/403 otherwise). */
function adminUserRequired(Config $conf): array
{
    $u = userIfRequired($conf);
    if ($u === null || !$u['is_admin']) {
        json_err(Lang::t('api.admin_only'), 403);
    }
    return $u;
}

/** Default system prompt ([agent] section). */
function defaultSystemPrompt(Config $conf): string
{
    $p = trim($conf->get('agent', 'system_prompt', ''));
    return $p !== '' ? $p : 'Tu es Hermes, un assistant utile. Réponds en français.';
}

/** Splits an URL path into non-empty segments. */
function pathSegments(string $path): array
{
    return array_values(array_filter(explode('/', $path), fn ($p) => $p !== ''));
}

// --- Helpers SSE -----------------------------------------------------------

/** Headers for an SSE stream. */
function sseHeaders(): void
{
    while (ob_get_level() > 0) {
        @ob_end_flush();
    }
    header('Content-Type: text/event-stream; charset=utf-8');
    header('Cache-Control: no-cache, no-transform');
    header('X-Accel-Buffering: no');
    header('Connection: keep-alive');
    @ini_set('output_buffering', '0');
    ob_implicit_flush(true);
}

/** Emits an SSE event. */
function sseSend(string $evenement, array $data): void
{
    echo 'event: ' . $evenement . "\n";
    echo 'data: ' . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n\n";
    @flush();
}

// --- Helpers: request stop (stop button) -----------------------------

/** Marker added to the saved text when the generation is stopped. */
const MARQUEUR_ARRET = '> ⏹ *Génération arrêtée.*';

/** Stop files directory (one .lock per in-flight request). */
function stopDir(): string
{
    $dir = __DIR__ . '/data/stop';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return $dir;
}

/** Stop file path for a request identifier. */
function cheminFichierStop(string $idDemande): string
{
    return stopDir() . '/' . $idDemande . '.lock';
}

/**
 * Stop request detection: file created by POST /api/stop
 * (stop button, handled by another worker) or client connection dropped
 * (closed tab).
 */
function demandeArretee(string $idDemande): bool
{
    if ($idDemande !== '' && is_file(cheminFichierStop($idDemande))) {
        return true;
    }
    return (bool) @connection_aborted();
}

/** Removes orphan stop files (older than $maxAge). */
function nettoyerFichiersStop(int $maxAge = 3600): void
{
    foreach (glob(stopDir() . '/*.lock') ?: [] as $fichier) {
        if (time() - filemtime($fichier) > $maxAge) {
            @unlink($fichier);
        }
    }
}

// ---------------------------------------------------------------------------
// API — Authentification
// ---------------------------------------------------------------------------

function routeLogin(Config $conf, array $in): never
{
    $user = Auth::verifyCredentials((string) ($in['username'] ?? ''), (string) ($in['password'] ?? ''));
    if ($user === null) {
        json_err(Lang::t('auth.invalid_credentials'), 401);
    }
    $token = Auth::createSession($user['id']);
    Auth::setCookie($token, $conf);
    json_out(['ok' => true, 'user' => $user]);
}

function routeRegister(Config $conf, array $in): never
{
    if (!$conf->getbool('auth', 'register', false)) {
        json_err(Lang::t('auth.registration_disabled'), 403);
    }
    [$ok, $msg] = Auth::createAccount((string) ($in['username'] ?? ''), (string) ($in['password'] ?? ''));
    if (!$ok) {
        json_err($msg, 400);
    }
    json_out(['ok' => true, 'message' => $msg]);
}

function routeLogout(Config $conf): never
{
    $token = (string) ($_COOKIE[Auth::COOKIE_NAME] ?? '');
    if ($token !== '') {
        Auth::revokeSession($token);
    }
    Auth::removeCookie($conf);
    json_out(['ok' => true]);
}

function routeMe(Config $conf): never
{
    $u = Auth::currentUser();
    if ($u === null) {
        json_out(['authentifie' => false], 401);
    }
    json_out(['authentifie' => true, 'user' => $u]);
}

function routePassword(Config $conf, array $in): never
{
    $u = userIfRequired($conf);
    if ($u === null) {
        json_err(Lang::t('api.not_authenticated'), 401);
    }
    [$ok, $msg] = Auth::changePassword(
        $u['id'],
        (string) ($in['actuel'] ?? ''),
        (string) ($in['nouveau'] ?? ''),
    );
    if (!$ok) {
        json_err($msg, 400);
    }
    json_out(['ok' => true, 'message' => $msg]);
}

function routeProfile(Config $conf, array $in): never
{
    $u = userIfRequired($conf);
    if ($u === null) {
        json_err(Lang::t('api.not_authenticated'), 401);
    }
    $sets = [];
    $params = [];
    if (isset($in['theme'])) {
        $theme = $in['theme'] === 'dark' ? 'dark' : 'light';
        $sets[] = 'theme = ?';
        $params[] = $theme;
    }
    if (empty($sets)) {
        json_err(Lang::t('api.no_data'), 400);
    }
    $params[] = $u['id'];
    Database::query('UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = ?', $params, 'exec');
    json_out(['ok' => true]);
}

function routeOidcStart(Config $conf): never
{
    if (!Oidc::isActive($conf)) {
        json_err(Lang::t('oidc.disabled'), 400);
    }
    $url = Oidc::buildAuthorizationUrl($conf);
    if ($url === null) {
        json_err(Lang::t('oidc.authorization_url_failed'), 500);
    }
    header('Location: ' . $url);
    exit;
}

/** OIDC callback (outside /api): exchanges the code, creates the session, redirects. */
function routeOidcCallback(Config $conf, string $base): never
{
    // Locale for the error messages (no session yet: header only).
    Lang::detect($_GET['lang'] ?? '', $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
    $code = isset($_GET['code']) ? (string) $_GET['code'] : null;
    $state = isset($_GET['state']) ? (string) $_GET['state'] : null;
    try {
        $claims = Oidc::processCallback($conf, $code, $state);
        $sub = (string) ($claims['sub'] ?? '');
        $pref = (string) ($claims['preferred_username'] ?? ($claims['email'] ?? ''));
        $user = Auth::resolveOrCreateOidcUser($sub, $pref);
        $token = Auth::createSession($user['id']);
        Auth::setCookie($token, $conf);
        header('Location: ' . $base . '/');
    } catch (OidcException $e) {
        header('Location: ' . $base . '/?erreur=' . rawurlencode($e->getMessage()));
    }
    exit;
}

// ---------------------------------------------------------------------------
// API — Config
// ---------------------------------------------------------------------------

function routeConfig(Config $conf, ?array $user): never
{
    $authMode = authMode($conf);
    $theme = 'light';
    if ($user !== null) {
        try {
            $row = Database::query(
                'SELECT theme FROM users WHERE id = ?',
                [$user['id']],
                'fetch'
            );
            if ($row && in_array($row['theme'], ['light', 'dark'], true)) {
                $theme = $row['theme'];
            }
        } catch (\Throwable) {
            // ignore
        }
    }
    // Levels actually accepted by the LLM server (chat template caps);
    // full list as fallback when the server reports none.
    $reasoningLevels = Llm::supportedLevels($conf);
    json_out([
        'version' => HERMES_VERSION,
        'page_title' => $conf->get('web', 'page_title', 'Hermes'),
        'page_icon' => $conf->get('web', 'page_icon', '📜'),
        'header' => $conf->get('web', 'header', 'Hermes'),
        'auth_mode' => $authMode,
        'register_enabled' => $conf->getbool('auth', 'register', false),
        'oidc_enabled' => $authMode === 'userpass' && Oidc::isActive($conf),
        'tts_enabled' => $conf->getbool('audio', 'tts', true),
        'dictation_enabled' => $conf->getbool('whisper', 'dictation', true),
        'amphores_mode' => $conf->get('amphores', 'mode', 'disabled'),
        'reasoning_mode' => strtolower($conf->get('llm', 'raisonnement', '')),
        'reasoning_levels' => $reasoningLevels !== [] ? $reasoningLevels : Llm::LEVELS,
        // False when the list above is the fallback (LLM down / no caps):
        // the client then defaults to 'none' instead of 'medium'.
        'reasoning_levels_detected' => $reasoningLevels !== [],
        // LLM server reachability: initial state of the client's header
        // indicator (then polled via /api/llm_status every 30 s).
        'llm_up' => Llm::serverUp($conf),
        // Detected model name via GET /v1/models (first entry in the list);
        // falls back to the config value when the server is unreachable.
        'llm_model_name' => Llm::detectedModelName($conf) ?: $conf->get('llm', 'model', ''),
        'model' => $conf->get('llm', 'model', ''),
        'theme' => $theme,
        'authentifie' => $user !== null,
        'seuil_upload_chunk' => $conf->getint('web', 'seuil_upload_chunk', 5242880),
        'taille_chunk' => $conf->getint('web', 'taille_chunk', 1048576),
        // SSH tools (admin opt-in): controls the display of the
        // mode toggle and the SSH key section of the client-side profile.
        'ssh_enabled' => $conf->getbool('tools', 'enable_ssh', false),
        'ssh_block_write' => SshGuard::writeModeBlocked($conf),
        // SSH password authentication (admin opt-out): controls the
        // "username + password" tab of the unlock modal.
        'ssh_password_allowed' => $conf->getbool('ssh', 'password_allowed', true),
    ]);
}

// ---------------------------------------------------------------------------
// API — System config (admin only)
// ---------------------------------------------------------------------------

function routeConfigAdminGet(Config $conf): never
{
    $configPath = __DIR__ . '/data/config.php';
    if (!is_file($configPath)) {
        json_err(Lang::t('config.file_not_found'), 404);
    }
    $config = include $configPath;
    json_out($config);
}

function routeConfigAdminSave(array $in): never
{
    $configPath = __DIR__ . '/data/config.php';
    $backupPath = $configPath . '.' . date('Ymd_His') . '.bak';

    // Backup
    if (is_file($configPath)) {
        copy($configPath, $backupPath);
    }

    // Validation: check that it is an array
    $newConfig = $in['config'] ?? null;
    if (!is_array($newConfig)) {
        json_err(Lang::t('config.invalid'), 400);
    }

    // Generate the PHP
    $exporte = var_export($newConfig, true);
    $contenu = "<?php\nreturn $exporte;\n";

    // Check the syntax in an isolated context
    $testFile = sys_get_temp_dir() . '/hermes_config_test_' . bin2hex(random_bytes(4)) . '.php';
    file_put_contents($testFile, '<?php' . "\n" . '$c = ' . $exporte . ";\nreturn \$c;");
    try {
        $testConfig = include $testFile;
        if (!is_array($testConfig)) {
            throw new \RuntimeException('Le fichier inclus ne retourne pas un tableau.');
        }
    } catch (\Throwable $e) {
        $debug = file_get_contents($testFile);
        error_log('Config save error: ' . $e->getMessage() . ' | Test file: ' . $debug);
        @unlink($testFile);
        @unlink($backupPath);
        json_err(Lang::t('config.invalid_php_syntax', ['msg' => $e->getMessage()]), 400);
    }
    @unlink($testFile);

    // Atomic write
    $tempFile = $configPath . '.tmp';
    if (file_put_contents($tempFile, $contenu) === false) {
        json_err(Lang::t('config.write_failed'), 500);
    }
    if (!rename($tempFile, $configPath)) {
        json_err(Lang::t('config.save_failed'), 500);
    }

    // Prune old backups: keep at most 5. Filenames embed a Ymd_His
    // timestamp, so lexicographic order = chronological order (newest
    // first after rsort).
    $maxBaks = 5;
    $baks = glob($configPath . '.*.bak') ?: [];
    rsort($baks);
    foreach (array_slice($baks, $maxBaks) as $oldConfBak) {
        @unlink($oldConfBak);
    }

    json_out(['ok' => true, 'message' => Lang::t('config.saved')]);
}

// ---------------------------------------------------------------------------
// API — Conversations
// ---------------------------------------------------------------------------

function routeConversationsList(Config $conf, ?array $user): never
{
    if ($user === null) {
        json_out([]);
    }
    json_out(Conversations::list($user['id']));
}

function routeConversationsCreate(Config $conf, ?array $user, array $in): never
{
    if ($user === null) {
        json_out(['id' => 0]);
    }
    $id = Conversations::create(
        $user['id'],
        Lang::t('conv.new'),
        (string) ($in['amphore_id'] ?? ''),
        (string) ($in['mode'] ?? '')
    );
    json_out(['id' => $id]);
}

function routeConversationsLoad(Config $conf, ?array $user, int $id): never
{
    if ($user === null) {
        json_out(['id' => $id, 'titre' => '', 'amphore_id' => '', 'messages' => []]);
    }
    $conv = Conversations::load($id, $user['id']);
    if ($conv === null) {
        json_err(Lang::t('conv.not_found'), 404);
    }
    json_out($conv);
}

function routeConversationsUpdate(Config $conf, ?array $user, int $id, array $in): never
{
    if ($user === null) {
        json_out(['ok' => true]);
    }
    if (isset($in['amphore_id'])) {
        [$ok, $msg] = Conversations::changeAmphora($id, $user['id'], (string) ($in['amphore_id'] ?? ''));
        if (!$ok) {
            json_err($msg, 400);
        }
        json_out(['ok' => true, 'message' => $msg]);
    }
    if (isset($in['titre'])) {
        [$ok, $msg] = Conversations::changeTitle($id, $user['id'], (string) $in['titre']);
        if (!$ok) {
            json_err($msg, 400);
        }
        json_out(['ok' => true, 'message' => $msg]);
    }
    if (isset($in['mode'])) {
        // SSH mode toggle ('read' / 'write').
        $mode = SshTools::normalizeMode((string) $in['mode']);
        [$ok, $msg] = Conversations::changeMode($id, $user['id'], $mode);
        if (!$ok) {
            json_err($msg, 400);
        }
        json_out(['ok' => true, 'message' => $msg, 'mode' => $mode]);
    }
    json_out(['ok' => true]);
}

function routeConversationsDelete(Config $conf, ?array $user, int $id): never
{
    if ($user === null) {
        json_out(['ok' => true]);
    }
    [$ok, $msg] = Conversations::delete($id, $user['id']);
    if (!$ok) {
        json_err($msg, 404);
    }
    json_out(['ok' => true, 'message' => $msg]);
}

// ---------------------------------------------------------------------------
// API — Share (view-only sharing of a conversation)
// ---------------------------------------------------------------------------

/**
 * Sub-route: /api/conversations/{id}/share (GET/POST/DELETE).
 * GET: current active share or 404. POST: create (409 if one is
 * already active). DELETE: revoke. Owner only.
 */
function routeConversationShare(Config $conf, string $methode, ?array $user, int $id): never
{
    if ($user === null) {
        json_err(Lang::t('share.not_found'), 404);
    }
    if ($methode === 'GET') {
        $partage = Shares::get($id, (int) $user['id']);
        if ($partage === null) {
            json_err(Lang::t('share.not_found'), 404);
        }
        json_out([
            'active' => true,
            'token' => $partage['token'],
            'url' => appBasePath($conf) . '/share/' . $partage['token'],
            'created_at' => $partage['created_at'],
        ]);
    }
    if ($methode === 'POST') {
        if (Shares::get($id, (int) $user['id']) !== null) {
            json_err(Lang::t('share.already_active'), 409);
        }
        [$ok, $msg, $token] = Shares::create($id, (int) $user['id']);
        if (!$ok) {
            json_err($msg, 404);
        }
        json_out([
            'ok' => true,
            'message' => $msg,
            'token' => $token,
            'url' => appBasePath($conf) . '/share/' . $token,
        ]);
    }
    if ($methode === 'DELETE') {
        [$ok, $msg] = Shares::revoke($id, (int) $user['id']);
        if (!$ok) {
            json_err($msg, 404);
        }
        json_out(['ok' => true, 'message' => $msg]);
    }
    json_err(Lang::t('api.unknown_route', ['methode' => $methode, 'path' => '/api/conversations/' . $id . '/share']), 404);
}

/** Route: GET /api/share/{token} — shared conversation (public, view-only). */
function routeShareJson(string $token): never
{
    $donnees = Shares::loadByToken($token);
    if ($donnees === null) {
        json_err(Lang::t('share.invalid'), 404);
    }
    header('Cache-Control: no-store');
    json_out($donnees);
}

// ---------------------------------------------------------------------------
// API — SSH (personal key of the user)
// ---------------------------------------------------------------------------

/** SSH status: registered key + fingerprint (passphrase is never cached). */
function routeSshStatus(Config $conf, array $user): never
{
    $status = SshKeys::status((int) $user['id']);
    json_out([
        'registered' => $status['registered'],
        'fingerprint' => $status['fingerprint'],
        'passphrase_required' => $status['passphrase_required'],
        'toggle_available' => !SshGuard::writeModeBlocked($conf),
    ]);
}

/**
 * Registers (or replaces) the user's personal SSH key.
 * Expected body: key (private key, PEM), passphrase (may be ''; used
 * ONLY to validate the key — never stored, asked again at every
 * invocation of the SSH tools).
 */
function routeSshRegister(Config $conf, array $user, array $in): never
{
    $key = (string) ($in['key'] ?? '');
    $passphrase = (string) ($in['passphrase'] ?? '');
    if (trim($key) === '') {
        json_err(Lang::t('ssh.key_required'), 400);
    }
    try {
        $result = SshKeys::register((int) $user['id'], $key, $passphrase);
    } catch (\RuntimeException $e) {
        json_err($e->getMessage(), 400);
    }
    // Replace key: any pending credential delivery (passphrase or
    // password) is invalidated.
    SshUnlock::purge((int) $user['id']);
    SshPassword::purge((int) $user['id']);
    json_out([
        'ok' => true,
        'message' => Lang::t('ssh.key_registered'),
        'fingerprint' => $result['fingerprint'],
        'status' => SshKeys::status((int) $user['id']),
    ]);
}

/** Deletes the user's personal SSH key (and any pending credential). */
function routeSshDelete(Config $conf, array $user): never
{
    SshKeys::delete((int) $user['id']);
    SshUnlock::purge((int) $user['id']);
    SshPassword::purge((int) $user['id']);
    json_out(['ok' => true, 'message' => Lang::t('ssh.key_deleted')]);
}

/**
 * Credential delivery during a chat (unlock modal, ssh_passphrase_required
 * / ssh_password_required events):
 *  - kind=passphrase (default): verifies the passphrase against the
 *    registered key, then deposits it (encrypted) for the waiting tool
 *    invocation. If the user ticked the "remember 5 minutes" checkbox,
 *    the line is kept for ssh.passphrase_duration seconds (reused by the
 *    next invocations); otherwise it is one-shot (consumed by the waiter,
 *    asked again next time).
 *  - kind=password: remote username + password (ssh.password_allowed).
 *    The password CANNOT be pre-validated here (only the remote host can
 *    check it): the username is validated locally (format), the password
 *    is deposited as-is (encrypted), bound to the endpoint (host + port
 *    echoed by the client) so an optional memory is reused for that
 *    endpoint only; a wrong password makes the tool re-ask, bounded.
 */
function routeSshUnlock(Config $conf, array $user, array $in): never
{
    $kind = (string) ($in['kind'] ?? 'passphrase');
    $userId = (int) $user['id'];
    $remember = !empty($in['remember']);

    if ($kind === 'password') {
        if (!$conf->getbool('ssh', 'password_allowed', true)) {
            json_err(Lang::t('ssh.password_disabled'), 403);
        }
        $username = trim((string) ($in['username'] ?? ''));
        if (!Ssh::isValidUser($username)) {
            json_err(Lang::t('ssh.invalid_user', ['user' => $username]), 400);
        }
        $password = (string) ($in['password'] ?? '');
        if ($password === '') {
            json_err(Lang::t('ssh.password_required'), 400);
        }
        // Deposited as-is (encrypted): only the remote host can validate
        // the password, a wrong one surfaces as "Permission denied".
        // The endpoint (host + port, echoed by the client from the
        // ssh_password_required event) binds the deposit: a remembered
        // line is only ever reused for the SAME endpoint, never sent to
        // another host. Unknown/invalid endpoint → stored as ''/0 (the
        // line still answers the wait it was deposited for, but no
        // automatic reuse).
        $host = trim((string) ($in['host'] ?? ''));
        $port = isset($in['port']) ? (int) $in['port'] : 0;
        if ($host === '' || strlen($host) > 253 || $port < 0 || $port > 65535) {
            $host = '';
            $port = 0;
        }
        $duration = $remember
            ? $conf->getint('ssh', 'passphrase_duration', 300)
            : $conf->getint('ssh', 'passphrase_wait_timeout', 120);
        SshPassword::store($userId, $username, $password, $duration, !$remember, $host, $port);
        json_out(['ok' => true, 'message' => Lang::t('ssh.password_delivered')]);
    }

    // kind=passphrase (default; any other value falls through here).
    $passphrase = (string) ($in['passphrase'] ?? '');
    if ($passphrase === '') {
        json_err(Lang::t('ssh.passphrase_required'), 400);
    }
    try {
        SshKeys::verifyPassphrase($userId, $passphrase);
    } catch (\RuntimeException $e) {
        json_err(Lang::t('ssh.key_or_passphrase_invalid'), 403);
    }
    if ($remember) {
        // Optional memory: encrypted line, reused while valid.
        $duration = $conf->getint('ssh', 'passphrase_duration', 300);
        SshUnlock::store($userId, $passphrase, $duration, false);
    } else {
        // One-shot: security expiry only, consumed by the waiter.
        $duration = $conf->getint('ssh', 'passphrase_wait_timeout', 120);
        SshUnlock::store($userId, $passphrase, $duration, true);
    }
    json_out(['ok' => true, 'message' => Lang::t('ssh.passphrase_delivered')]);
}

// ---------------------------------------------------------------------------
// API — Amphores
// ---------------------------------------------------------------------------

function routeAmphoresList(Config $conf, ?array $user): never
{
    if ($user === null) {
        // none mode: only global amphorae are visible.
        $con = Database::pdo();
        $globales = $con->query(
            "SELECT id, nom, description, system_prompt, created_at
             FROM amphores_global ORDER BY nom ASC"
        )->fetchAll();
        json_out(array_map(fn ($a) => [
            'id' => $a['id'], 'nom' => $a['nom'], 'description' => $a['description'] ?? '',
            'system_prompt' => $a['system_prompt'], 'niveau' => 'global',
            'created_at' => (int) $a['created_at'],
        ], $globales));
    }
    json_out(Amphores::listFor($user['id']));
}

function routeAmphoresCreate(Config $conf, ?array $user, array $in): never
{
    $estGlobal = !empty($in['global']);
    if ($estGlobal) {
        $admin = adminUserRequired($conf);
        $id = Amphores::create(
            (string) ($in['nom'] ?? ''),
            (string) ($in['system_prompt'] ?? ''),
            (string) ($in['description'] ?? ''),
            $admin['id'],
            true,
        )['id'];
        json_out(['id' => $id]);
    }
    if ($user === null) {
        json_err(Lang::t('api.not_authenticated'), 401);
    }
    $id = Amphores::create(
        (string) ($in['nom'] ?? ''),
        (string) ($in['system_prompt'] ?? ''),
        (string) ($in['description'] ?? ''),
        $user['id'],
        false,
    )['id'];
    json_out(['id' => $id]);
}

function routeAmphoresUpdate(Config $conf, string $id, array $in): never
{
    // A user updates their personal amphorae; an admin can modify
    // any amphora (global or personal).
    $u = userIfRequired($conf);
    if ($u === null) {
        json_err(Lang::t('api.not_authenticated'), 401);
    }
    [$ok, $msg] = Amphores::update(
        $id,
        (string) ($in['nom'] ?? ''),
        (string) ($in['system_prompt'] ?? ''),
        (string) ($in['description'] ?? ''),
        $u['id'],
        $u['is_admin'],
    );
    if (!$ok) {
        json_err($msg, 400);
    }
    json_out(['ok' => true, 'message' => $msg]);
}

function routeAmphoresDelete(Config $conf, string $id): never
{
    // A user deletes their personal amphorae; an admin can delete
    // any amphora (global or personal).
    $u = userIfRequired($conf);
    if ($u === null) {
        json_err(Lang::t('api.not_authenticated'), 401);
    }
    [$ok, $msg] = Amphores::delete($id, $u['id'], $u['is_admin']);
    if (!$ok) {
        json_err($msg, 400);
    }
    json_out(['ok' => true, 'message' => $msg]);
}

// ---------------------------------------------------------------------------
// API — Users (admin)
// ---------------------------------------------------------------------------

function routeUsersList(Config $conf): never
{
    adminUserRequired($conf);
    json_out(Auth::listUsers());
}

function routeUsersCreate(Config $conf, array $in): never
{
    adminUserRequired($conf);
    [$ok, $msg] = Auth::createAccount((string) ($in['username'] ?? ''), (string) ($in['password'] ?? ''));
    if (!$ok) {
        json_err($msg, 400);
    }
    json_out(['ok' => true, 'message' => $msg]);
}

function routeUsersUpdate(Config $conf, int $id, array $in): never
{
    $admin = adminUserRequired($conf);

    if (array_key_exists('is_admin', $in)) {
        [$ok, $msg] = Auth::setAdmin($id, (bool) $in['is_admin']);
        if (!$ok) {
            json_err($msg, 400);
        }
    }
    if (array_key_exists('is_active', $in)) {
        [$ok, $msg] = Auth::setActive($id, (bool) $in['is_active'], $admin['id']);
        if (!$ok) {
            json_err($msg, 400);
        }
    }
    if (!empty($in['password'])) {
        [$ok, $msg] = Auth::resetPassword($id, (string) $in['password']);
        if (!$ok) {
            json_err($msg, 400);
        }
    }
    json_out(['ok' => true]);
}

// ---------------------------------------------------------------------------
// API — TTS
// ---------------------------------------------------------------------------

function routeTts(Config $conf, array $in): never
{
    // Split TTS synthesizes several pieces sequentially: the .user.ini
    // execution limit (300 s) must not cut the whole generation short.
    set_time_limit(900);
    $text = (string) ($in['texte'] ?? '');
    $msgId = (int) ($in['message_id'] ?? 0);
    if (trim($text) === '') {
        json_err(Lang::t('tts.empty_text'), 400);
    }
    try {
        [$data, $mime] = Tools::generateTts($text, $conf);
    } catch (\Throwable $e) {
        json_err(Lang::t('tts.error', ['msg' => $e->getMessage()]), 502);
    }
    if ($msgId > 0) {
        $audioB64 = base64_encode($data);
        try {
            $con = Database::pdo();
            $stmt = $con->prepare("UPDATE messages SET audio_b64 = ? WHERE id = ?");
            $stmt->execute([$audioB64, $msgId]);
        } catch (\Throwable) {
            // Silent: a DB error must not block TTS
        }
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . strlen($data));
    header('Content-Disposition: inline; filename="hermes-tts"');
    echo $data;
    exit;
}

// ---------------------------------------------------------------------------
// API — Voice dictation (micro recording -> whisper.cpp)
// ---------------------------------------------------------------------------

/**
 * Route: POST /api/dictation — Transcribes a micro recording sent as
 * multipart (the “fichier” field). The browser sends webm/opus or
 * mp4/aac depending on the engine (MediaRecorder); the ffmpeg normalization
 * and the transcription reuse the existing Tools::transcribeAudio() pipeline.
 */
function routeDictation(Config $conf): never
{
    // Dictation is governed only by whisper.dictation; the
    // tools.enable_transcrire_audio tool stays independent (transcription of
    // audio/video files attached to the conversation).
    if (!$conf->getbool('whisper', 'dictation', true)) {
        json_err(Lang::t('dictation.disabled'), 403);
    }

    if (empty($_FILES['fichier']) || ($_FILES['fichier']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $codeErreur = (int) ($_FILES['fichier']['error'] ?? UPLOAD_ERR_NO_FILE);
        if (in_array($codeErreur, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            json_err(Lang::t('dictation.too_large_upload_limit'), 413);
        }
        json_err(Lang::t('dictation.missing'), 400);
    }
    $f = $_FILES['fichier'];
    $taille = (int) ($f['size'] ?? 0);
    if ($taille <= 0) {
        json_err(Lang::t('dictation.empty'), 400);
    }
    // 25 MB: a 5 min recording weighs ~1 MB in Opus, the margin is
    // there to block abnormal uploads.
    $maxTaille = 25 * 1024 * 1024;
    if ($taille > $maxTaille) {
        json_err(Lang::t('dictation.too_large'), 413);
    }
    $tmpName = (string) ($f['tmp_name'] ?? '');
    if ($tmpName === '' || !is_file($tmpName)) {
        json_err(Lang::t('dictation.temp_file_not_found'), 500);
    }
    // Maximum duration: 10 min (the client stops at 5 min).
    if (Tools::fileDurationSeconds($tmpName) > 600) {
        json_err(Lang::t('dictation.too_long'), 413);
    }

    $donnees = @file_get_contents($tmpName);
    if ($donnees === false || $donnees === '') {
        json_err(Lang::t('dictation.read_failed'), 500);
    }
    $nom = (string) ($f['name'] ?? '') ?: 'enregistrement.webm';

    $texte = Tools::transcribeAudio($donnees, $nom, $conf);
    if (str_starts_with($texte, '⚠️')) {
        json_err($texte, 502);
    }
    json_out(['texte' => $texte]);
}

// ---------------------------------------------------------------------------
// API — Chat (boucle LLM + outils, streaming SSE)
// ---------------------------------------------------------------------------

/**
 * Deterministic tool_choice detection (like the Python version):
 *  - URL of a whitelisted video domain -> transcribeVideoUrl
 *  - any other URL -> toolFetchPage
 * Returns a "function" dict to force, or null.
 */
function detectToolChoiceUrl(string $prompt, Config $conf, array $nomsOutils): ?array
{
    if (!preg_match_all('#https?://[^\s<>"\']+#', $prompt, $m)) {
        return null;
    }
    $urls = $m[0];
    if (in_array('transcribeVideoUrl', $nomsOutils, true)) {
        foreach ($urls as $u) {
            if (Tools::allowedVideoUrl($u, $conf)) {
                return ['type' => 'function', 'function' => ['name' => 'transcribeVideoUrl']];
            }
        }
    }
    if (in_array('toolFetchPage', $nomsOutils, true)) {
        return ['type' => 'function', 'function' => ['name' => 'toolFetchPage']];
    }
    return null;
}

/**
 * Deterministic detection of a request for a downloadable file generation.
 * Forces the generateFile tool so the file is actually created on the
 * server (and thus comes with a download link), even for
 * markdown or text the model would otherwise produce in plain form.
 * Returns a "function" dict to force, or null.
 */
function detectToolChoiceFichier(string $prompt, array $nomsOutils): ?array
{
    if (!in_array('generateFile', $nomsOutils, true)) {
        return null;
    }
    $forcer = fn () => ['type' => 'function', 'function' => ['name' => 'generateFile']];
    // 1. Explicit file extension: .md, .csv, .xlsx, .pptx, .odt, .txt, ...
    if (preg_match('/\.(md|markdown|csv|xlsx|xls|ods|txt|docx|odt|pdf|pptx|odp|ppt|html|htm|json|tsv|xml|svg)\b/i', $prompt)) {
        return $forcer();
    }
    // 2. Explicit format keyword (markdown, excel, xlsx, csv, pdf, docx,
    //    odt, ods, odp, libreoffice, powerpoint, présentation...) in a
    //    file context:
    //    « un excel », « en csv », « fichier markdown », « un rapport pdf »,
    //    « convertis en xlsx », « une présentation pptx », « en odt »...
    if (preg_match('/\b(un|une|en|dans|vers|sous|de|pour|des|mon|ma|mes|ton|ta|tes|notre|format|fichier|document|rapport|tableur)\s+(markdown|excel|xlsx|csv|pdf|docx|odt|ods|odp|libreoffice|openoffice|txt|pptx|powerpoint|presentation|présentation|diaporama|slides|spreadsheet|svg)\b/i', $prompt)
        || preg_match('/\b(markdown|excel|xlsx|csv|pdf|docx|odt|ods|odp|libreoffice|openoffice|txt|pptx|powerpoint|presentation|présentation|diaporama|slides|spreadsheet|svg)\s+(fichier|document|tableau|rapport|de|des|avec|contenant|listant|format)\b/i', $prompt)
        || preg_match('/(^|\n)\s*(markdown|excel|xlsx|csv|pdf|docx|odt|ods|odp|libreoffice|openoffice|txt|pptx|powerpoint|presentation|présentation|diaporama|slides|spreadsheet)\b/i', $prompt)) {
        return $forcer();
    }
    // 3. Request to put into file form: « dans un fichier », « en fichier »,
    //    « sous forme de document »...
    if (preg_match('/\b(dans|en)\s+(?:(un|une)\s+)?(fichier|document)\b/i', $prompt)
        || preg_match('/\bsous forme de\s+(?:(un|une)\s+)?(fichier|document)\b/i', $prompt)) {
        return $forcer();
    }
    // 4. Creation / export verb + fichier, document, rapport,
    //    présentation, export...
    if (preg_match(
        '/\b(générer|generer|génère|genere|generate|créer|creer|crée|cree|create|création|creation|exporter|exporte|export|produire|produis|produit|fabriquer|fabrique|rédiger|rediger|rédige|redige|préparer|preparer|prépare|prepare|établir|etablir|établis|etabli|composer|compose|dresser|dresse|faire|fais|donner|donne|donnes|fournir|fournis|veux|veut|voudrais|voudra|aimerais|aimerait)\b[^\n]{0,80}\b(fichier|document|rapport|export|exportation|file|spreadsheet|presentation|présentation|diaporama|powerpoint|pptx|odt|ods|odp|libreoffice|svg)\b/i',
        $prompt,
    )) {
        return $forcer();
    }
    return null;
}

/**
 * Reads the chat request (JSON or multipart if an attached file or chunked upload).
 * @return array{message:string, conversation_id:string, reasoning:string, amphore_id:string, ephemeral:bool, fichier:?array{contenu:string,nom:string,mime:string}, upload_id:string, demande_id:string, lang:string}
 */
/** Human-readable message for a PHP upload error code. */
function messageErreurUpload(int $err): string
{
    return match ($err) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE =>
            Lang::t('upload.file_too_large', ['max' => (string) ini_get('upload_max_filesize')]),
        UPLOAD_ERR_PARTIAL =>
            Lang::t('upload.interrupted'),
        default =>
            Lang::t('upload.receive_error', ['err' => (string) $err]),
    };
}

function readChatRequest(): array
{
    $ct = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
    if (stripos($ct, 'multipart/form-data') !== false) {
        $fichier = null;
        $fichierErreur = '';
        $uploadId = (string) ($_POST['upload_id'] ?? '');
        $lang = (string) ($_POST['lang'] ?? '');
        if ($lang !== '') {
            // Explicit body parameter wins over the route-level detection.
            Lang::detect($lang, $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
        }
        if (!empty($_FILES['fichier'])) {
            $errUpload = (int) ($_FILES['fichier']['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($errUpload === UPLOAD_ERR_OK) {
                $fichier = [
                    'contenu' => (string) file_get_contents($_FILES['fichier']['tmp_name']),
                    'nom' => (string) $_FILES['fichier']['name'],
                    'mime' => (string) $_FILES['fichier']['type'],
                ];
            } elseif ($errUpload !== UPLOAD_ERR_NO_FILE) {
                // Rejected file (size, partial transfer, server error):
                // report it instead of silently dropping the attachment.
                $fichierErreur = messageErreurUpload($errUpload);
            }
        }
        return [
            'message' => (string) ($_POST['message'] ?? ''),
            'conversation_id' => (string) ($_POST['conversation_id'] ?? ''),
            'reasoning' => (string) ($_POST['reasoning'] ?? ''),
            'amphore_id' => (string) ($_POST['amphore_id'] ?? ''),
            'mode' => (string) ($_POST['mode'] ?? ''),
            'ephemeral' => !empty($_POST['ephemeral']),
            'fichier' => $fichier,
            'fichier_erreur' => $fichierErreur,
            'upload_id' => $uploadId,
            'demande_id' => (string) ($_POST['demande_id'] ?? ''),
            'lang' => $lang,
        ];
    }
    $d = readJson();
    $lang = (string) ($d['lang'] ?? '');
    if ($lang !== '') {
        // Explicit body parameter wins over the route-level detection.
        Lang::detect($lang, $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
    }
    return [
        'message' => (string) ($d['message'] ?? ''),
        'conversation_id' => (string) ($d['conversation_id'] ?? ''),
        'reasoning' => (string) ($d['reasoning'] ?? ''),
        'amphore_id' => (string) ($d['amphore_id'] ?? ''),
        'mode' => (string) ($d['mode'] ?? ''),
        'ephemeral' => !empty($d['ephemeral']),
        'debut' => (string) ($d['debut'] ?? ''),
        'fichier' => null,
        'fichier_erreur' => '',
        'upload_id' => (string) ($d['upload_id'] ?? ''),
        'demande_id' => (string) ($d['demande_id'] ?? ''),
        'lang' => $lang,
    ];
}

/**
 * Rebuilds the content of a past user message that carries a persisted
 * transcription, so the LLM sees the transcript in the context (truncated
 * to the file context limit) followed by the original question.
 */
function transcriptionInContext(string $transcription, string $source, string $question): string
{
    $limite = Upload::contextLimit();
    $texte = $transcription;
    $tronque = false;
    if (mb_strlen($texte, 'UTF-8') > $limite) {
        $texte = mb_substr($texte, 0, $limite, 'UTF-8');
        $tronque = true;
    }
    $header = $source !== ''
        ? Lang::t('transcription.context_header_source', ['source' => $source])
        : Lang::t('transcription.context_header');
    $bloc = $header . "\n" . $texte
        . ($tronque ? ' ' . Lang::t('transcription.context_truncated') : '')
        . "\n" . Lang::t('transcription.context_end') . "\n\n";
    return $bloc . $question;
}

/**
 * MIME type of an image piece for re-injection: prefers the MIME stored
 * in pieces_jointes, falls back to the file extension (rows saved before
 * the MIME was recorded), and finally to JPEG (most common vision input).
 *
 * @param list<array<string, mixed>> $pieces
 */
function mimeImageDepuisPieces(array $pieces): string
{
    foreach ($pieces as $piece) {
        $mime = (string) ($piece['mime'] ?? '');
        if (str_starts_with($mime, 'image/')) {
            return $mime;
        }
    }
    $ext = strtolower(pathinfo((string) ($pieces[0]['nom'] ?? ''), PATHINFO_EXTENSION));
    return match ($ext) {
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        default => 'image/jpeg',
    };
}

/**
 * Conversation loop: LLM calls + tool execution, SSE streaming.
 * Events emitted: conversation, etape, outil, outil_resultat, delta,
 * pieces_jointes, erreur, fin.
 */
function routeChat(Config $conf, ?array $user): void
{
    $req = readChatRequest();
    $message = trim($req['message']);
    if ($message === '') {
        json_err(Lang::t('chat.empty_message'), 400);
    }
    if ($req['fichier_erreur'] !== '') {
        json_err($req['fichier_erreur'], 400);
    }

    $ephemeral = !empty($req['ephemeral']);
    $persistent = persistenceActive($conf) && !$ephemeral;
    $userId = $user['id'] ?? 0;
    $userLevel = $req['reasoning'] !== '' ? $req['reasoning'] : null;
    $requestStart = !empty($req['debut']) ? (int) $req['debut'] : 0;
    $userMsgId = 0; // id of the user message being saved (transcription & image persistence)

    // Request identifier: capability of the stop button (POST /api/stop
    // creates data/stop/<id>.lock, checked at each control point below).
    $idDemande = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $req['demande_id']);
    nettoyerFichiersStop();

    $llm = new Llm($conf, fn () => demandeArretee($idDemande));
    // SSH mode ('read' or 'write'): requested value for a new
    // conversation; overridden by the conversation's own mode below
    // (the conversation row is the source of truth).
    $mode = SshTools::normalizeMode((string) $req['mode']);
    $icones = Tools::icons();

    sseHeaders();
    Heartbeat::start(); // keep the connection alive during long silent tool calls

    // tool_call tags hallucinated by some models (Qwen...).
    $tagOuverture = '<' . 'tool_call';
    $tagFermeture = '</' . 'tool_call>';

    try {
        // 1. Conversation (persistante seulement en mode userpass).
        $convId = 0;
        if ($persistent) {
            $demande = (int) $req['conversation_id'];
            if ($demande > 0) {
                $existant = Conversations::load($demande, $userId);
                if ($existant === null) {
                    sseSend('erreur', ['message' => Lang::t('conv.not_found')]);
                    return;
                }
                if ($req['amphore_id'] !== '') {
                    Conversations::changeAmphora($demande, $userId, $req['amphore_id']);
                }
                // The conversation mode (toggled in the interface) wins
                // over the requested value.
                $mode = $existant['mode'];
                $convId = $demande;
            } else {
                $convId = Conversations::create($userId, Lang::t('conv.new'), $req['amphore_id'], $mode);
            }
            sseSend('conversation', ['id' => $convId, 'mode' => $mode]);
        }

        // Tool catalog: computed after mode resolution (SSH tools are
        // filtered by mode — ssh_write_file removed in read-only mode).
        $outils = Tools::activeTools($conf, $mode);
        $nomsOutils = array_map(fn ($o) => (string) ($o['function']['name'] ?? ''), $outils);

        // 2. Attached file (direct or chunked upload).
        $fileInfo = null;
        $activeAudio = null;
        $attachments = [];
        $uploadIdToClean = '';
        if ($req['fichier'] !== null) {
            $fileInfo = Upload::extract($req['fichier']['contenu'], $req['fichier']['nom'], $req['fichier']['mime']);
            $attachments = [[
                'nom' => $fileInfo['nom'],
                'type' => $fileInfo['type'],
                'taille' => strlen($req['fichier']['contenu']),
                'mime' => $fileInfo['mime'],
            ]];
            if ($fileInfo['type'] === 'audio') {
                $activeAudio = $fileInfo;
            }
        } elseif ($req['upload_id'] !== '') {
            $uploadIdToClean = $req['upload_id'];
            $assembly = UploadChunks::reassemble($uploadIdToClean);
            if ($assembly['status'] !== 'ok') {
                sseSend('erreur', ['message' => $assembly['message'] ?? Lang::t('upload.assembly_failed')]);
                return;
            }
            $fileInfo = Upload::extractFromFile($assembly['chemin'], $assembly['nom'], $assembly['mime'] ?? 'application/octet-stream');
            $attachments = [[
                'nom' => $assembly['nom'],
                'type' => $fileInfo['type'],
                'taille' => $assembly['taille'] ?? filesize($assembly['chemin']),
                'mime' => $fileInfo['mime'],
            ]];
            if ($fileInfo['type'] === 'audio') {
                $activeAudio = $fileInfo;
                $tempAudioPath = $assembly['chemin'];
            } else {
                @unlink($assembly['chemin']);
            }
        }
        $userMessageLlm = $fileInfo !== null
            ? Upload::messageWithFile($fileInfo, $message)
            : ['role' => 'user', 'content' => $message];

        // 3. History + system prompt (BEFORE adding the current message).
        //    Blobs (file_b64) are loaded here for LLM re-injection only;
        //    client-facing routes use Conversations::load() without them.
        $conv = $persistent ? Conversations::load($convId, $userId, true) : null;
        $amphoreId = (string) ($conv['amphore_id'] ?? ($req['amphore_id'] !== '' ? $req['amphore_id'] : ''));
        $systemPrompt = Amphores::systemPrompt($amphoreId, $userId);
        $systemPrompt = $systemPrompt ?? defaultSystemPrompt($conf);

        $llmMessages = [['role' => 'system', 'content' => $systemPrompt]];
        if ($conv !== null) {
            // Image re-injection window: only the N most recent uploaded
            // images (messages.file_b64) are re-sent as multimodal content,
            // bounding the vision-token cost on long conversations
            // (web.images_max_contexte; 0 = never re-inject).
            $maxImages = $conf->getint('web', 'images_max_contexte', 10);
            $nbImages = 0;
            foreach ($conv['messages'] as $m) {
                if ($m['role'] === 'user' && !empty($m['file_b64'])) {
                    $nbImages++;
                }
            }
            $indexImage = 0;
            foreach ($conv['messages'] as $m) {
                $content = (string) $m['content'];
                // Re-inject a previously transcribed audio/video so the LLM
                // can answer follow-ups without re-running the transcription.
                $transcription = (string) ($m['meta']['transcription'] ?? '');
                if ($m['role'] === 'user' && $transcription !== '') {
                    $content = transcriptionInContext($transcription, (string) ($m['meta']['source'] ?? ''), $content);
                }
                // Re-inject a previously uploaded image (stored as base64),
                // in the same multimodal format as the upload turn itself —
                // most recent images only (see window above).
                $fileB64 = (string) ($m['file_b64'] ?? '');
                if ($m['role'] === 'user' && $fileB64 !== '') {
                    if ($indexImage >= $nbImages - $maxImages) {
                        $content = [
                            ['type' => 'image_url', 'image_url' => ['url' => 'data:' . mimeImageDepuisPieces((array) $m['pieces_jointes']) . ';base64,' . $fileB64]],
                            ['type' => 'text', 'text' => $content],
                        ];
                    }
                    $indexImage++;
                }
                $llmMessages[] = ['role' => (string) $m['role'], 'content' => $content];
            }
        }
        $llmMessages[] = $userMessageLlm;

        // 4. Save the user message.
        if ($persistent) {
            $userMsgId = Conversations::addMessage($convId, $userId, 'user', $message, $attachments);
            // Persist an uploaded image (base64) so vision follow-ups on
            // later turns can re-inject it (window: web.images_max_contexte).
            if ($fileInfo !== null && $fileInfo['type'] === 'image' && !empty($fileInfo['b64'])) {
                Conversations::attachFile($convId, $userMsgId, (string) $fileInfo['b64']);
            }
        }

        // 5. First call (non-streaming, with tools) to detect tool_calls.
        //    tool_choice can be forced: URL -> fetch tool,
        //    file request -> generateFile (guarantees the file creation
        //    and thus the download link, even for markdown).
        $choiceFichier = detectToolChoiceFichier($message, $nomsOutils);
        $toolChoice = detectToolChoiceUrl($message, $conf, $nomsOutils) ?? $choiceFichier ?? 'auto';
        try {
            $aiMessage = $llm->completion($llmMessages, $outils, $toolChoice, $userLevel);
        } catch (RequestAbortedException $e) {
            throw $e; // Stop by the user: the outer catch handles persistence.
        } catch (\Throwable $e) {
            // Forced tool_choice rejected: retry in "auto".
            if (is_array($toolChoice)) {
                try {
                    $aiMessage = $llm->completion($llmMessages, $outils, 'auto', $userLevel);
                } catch (\Throwable $e2) {
                    sseSend('erreur', ['message' => Lang::t('chat.llm_error', ['msg' => $e2->getMessage()])]);
                    return;
                }
            } else {
                sseSend('erreur', ['message' => Lang::t('chat.llm_error', ['msg' => $e->getMessage()])]);
                return;
            }
        }

        if (!empty($aiMessage['tool_calls'])) {
            // --- Tool execution setup (the iterative loop is below) ---
            $responseParts = [];
            $fichiersGenere = [];
            $transcriptionDuTour = null; // captured transcript (persisted after the loop)
            $sourceTranscription = '';   // source label (file name or video URL)
            // SSH context: SSE notifier (unlock modal via the
            // ssh_passphrase_required / ssh_password_required events)
            // and tick (heartbeat + stop check) used while waiting for
            // a credential (passphrase or password).
            $sshCtx = [
                'notifier' => static function (string $evenement, array $donnees): void {
                    sseSend($evenement, $donnees);
                },
                'tick' => static function () use ($idDemande): void {
                    Heartbeat::tick();
                    if (demandeArretee($idDemande)) {
                        throw new RequestAbortedException(Lang::t('chat.stopped'));
                    }
                },
            ];
            $runToolTurns = function (array $turnAiMessage) use (
                &$llmMessages, &$responseParts, &$fichiersGenere,
                &$transcriptionDuTour, &$sourceTranscription,
                $conf, $activeAudio, $userId, $convId, $icones, $idDemande, $mode, $sshCtx,
            ): void {
                $llmMessages[] = $turnAiMessage;
                foreach ($turnAiMessage['tool_calls'] as $call) {
                    // Stop control point (a tool already in progress cannot
                    // be interrupted: the stop takes effect here).
                    if (demandeArretee($idDemande)) {
                        throw new RequestAbortedException(Lang::t('chat.stopped'));
                    }
                    $toolName = (string) ($call['function']['name'] ?? '');
                    $decodedArgs = json_decode((string) ($call['function']['arguments'] ?? '{}'), true);
                    $args = is_array($decodedArgs) ? $decodedArgs : [];
                    $label = $icones[$toolName] ?? ('🔧 ' . $toolName);

                    sseSend('outil', ['etape' => 'demarrage', 'nom' => $toolName, 'label' => $label, 'args' => $args]);

                    try {
                        $toolResult = Tools::executeTool($toolName, $args, $conf, $activeAudio, $userId, (string) $convId, $mode, $sshCtx);
                    } catch (RequestAbortedException $e) {
                        throw $e; // Stop by the user: the outer catch handles persistence.
                    } catch (\Throwable $e) {
                        $toolResult = Lang::t('tool.error', ['nom' => $toolName, 'msg' => $e->getMessage()]);
                    }

                    // Capture transcriptions to persist them in the conversation:
                    // follow-ups then reuse the text instead of re-transcribing.
                    if ($toolName === 'transcribeAudio' || $toolName === 'transcribeVideoUrl') {
                        if (trim($toolResult) !== '') {
                            $transcriptionDuTour = $toolResult;
                            $sourceTranscription = $toolName === 'transcribeAudio'
                                ? (string) ($activeAudio['nom'] ?? '')
                                : (string) ($args['url'] ?? '');
                        }
                    }

                    $toolResultLlm = $toolResult;
                    if ($toolName === 'generateFile') {
                        $parsed = json_decode($toolResult, true);
                        if (is_array($parsed) && !empty($parsed['__fichier_genere__'])) {
                            // File saved on disk: the download link
                            // is added at the end of the final message (not in the tool block).
                            $fichiersGenere[] = [
                                'nom' => (string) ($parsed['nom'] ?? ''),
                                'url' => (string) ($parsed['telechargement_url'] ?? ''),
                            ];
                            $toolResultLlm = Lang::t('chat.file_generated', [
                                'nom' => (string) ($parsed['nom'] ?? ''),
                                'fmt' => strtoupper((string) ($parsed['format'] ?? '')),
                            ]);
                        }
                    } elseif ($toolName === 'generateImage') {
                        $parsed = json_decode($toolResult, true);
                        if (is_array($parsed) && !empty($parsed['__image_generee__'])) {
                            $responseParts[] = $parsed + ['type' => 'image'];
                            $toolResultLlm = Lang::t('chat.image_generated', ['nom' => (string) ($parsed['nom'] ?? '')]);
                        }
                    }

                    sseSend('outil_resultat', ['nom' => $toolName, 'label' => $label, 'resultat' => $toolResultLlm]);

                    $llmMessages[] = [
                        'role' => 'tool',
                        'tool_call_id' => (string) ($call['id'] ?? ''),
                        'name' => $toolName,
                        'content' => $toolResultLlm,
                    ];
                }
            };

            // --- Tool loop (max 42 rounds: 42 because it's the answer) ---
            // Execute the tool calls of the current round, feed the
            // results back to the model, then ask it again for as long
            // as it keeps requesting tools. Iterative tools (SSH,
            // fetch→file chains, transcription…) can now chain calls
            // based on previous results instead of being limited to a
            // single batch. Safety cap: 42 rounds.
            $maxToolTurns = 42;
            $toolTurn = 0;
            $currentAiMessage = $aiMessage;
            while (!empty($currentAiMessage['tool_calls'])) {
                if ($toolTurn >= $maxToolTurns) {
                    break; // Safety cap reached.
                }
                $toolTurn++;
                $runToolTurns($currentAiMessage);
                // Stop control point before asking the model again.
                if (demandeArretee($idDemande)) {
                    throw new RequestAbortedException(Lang::t('chat.stopped'));
                }
                try {
                    $currentAiMessage = $llm->completion($llmMessages, $outils, 'auto', $userLevel);
                } catch (RequestAbortedException $e) {
                    throw $e; // User stop: the outer catch handles persistence.
                } catch (\Throwable) {
                    // LLM unreachable: leave the loop, the final synthesis
                    // will report with the results at hand.
                    break;
                }
            }

            // Cleanup of the temporary audio/video file after tool execution
            if (isset($tempAudioPath) && is_file($tempAudioPath)) {
                @unlink($tempAudioPath);
                unset($tempAudioPath);
            }

            // Persist the transcription (if any) into the user message's meta,
            // so it is re-injected into the context on the following turns.
            if ($persistent && $userMsgId > 0 && $transcriptionDuTour !== null) {
                Conversations::attachTranscription($convId, $userMsgId, $transcriptionDuTour, $sourceTranscription);
            }

            // --- Final synthesis (non-streaming, like the original) ---
            if (demandeArretee($idDemande)) {
                throw new RequestAbortedException(Lang::t('chat.stopped'));
            }
            sseSend('etape', ['texte' => Lang::t('chat.step_writing')]);
            $thinkingSynthesis = ''; // thinking of the final synthesis (thinking models)
            try {
                $final = $llm->completion($llmMessages, null, null, $userLevel);
                $finalText = (string) ($final['content']
                    ?? $final['reasoning_content'] ?? '');
                $thinkingSynthesis = (string) ($final['reasoning_content'] ?? '');
            } catch (RequestAbortedException $e) {
                throw $e;
            } catch (\Throwable $e) {
                $finalText = Lang::t('chat.synthesis_error', ['msg' => $e->getMessage()]);
            }

            // Anti-hallucination: some models (Qwen...) emit a
            // tool_call in plain text although the tool is already executed.
            if (str_contains($finalText, $tagOuverture)) {
                $messagesRetry = $llmMessages + [[
                    'role' => 'system',
                    'content' => Lang::t('chat.anti_hallucination_reminder'),
                ]];
                try {
                    $retryResult = $llm->completion($messagesRetry, null, null, $userLevel);
                    $retryText = (string) ($retryResult['content']
                        ?? $retryResult['reasoning_content'] ?? '');
                    if (trim($retryText) !== '' && !str_contains($retryText, $tagOuverture)) {
                        $finalText = $retryText;
                        $thinkingSynthesis = (string) ($retryResult['reasoning_content'] ?? '');
                    } else {
                        // Second attempt: remove the tags from the original text
                        // and add a user message to force a response.
                        $finalText = trim((string) preg_replace('/' . preg_quote($tagOuverture, '/') . '.*?' . preg_quote($tagFermeture, '/') . '/s', '', $finalText));
                        if ($finalText === '') {
                            // The model produced nothing: force a simple response
                            $messagesForce = $llmMessages + [
                                ['role' => 'user', 'content' => Lang::t('chat.confirm_task')],
                            ];
                            try {
                                $forceResult = $llm->completion($messagesForce, null, null, $userLevel);
                                $forceText = (string) ($forceResult['content']
                                    ?? $forceResult['reasoning_content'] ?? '');
                                if (trim($forceText) !== '' && !str_contains($forceText, $tagOuverture)) {
                                    $finalText = $forceText;
                                    $thinkingSynthesis = (string) ($forceResult['reasoning_content'] ?? '');
                                }
                            } catch (\Throwable $e) {
                                $finalText = Lang::t('chat.model_failed', ['msg' => $e->getMessage()]);
                            }
                        }
                    }
                } catch (RequestAbortedException $e) {
                    throw $e;
                } catch (\Throwable $e) {
                    $finalText = trim((string) preg_replace('/' . preg_quote($tagOuverture, '/') . '.*?' . preg_quote($tagFermeture, '/') . '/s', '', $finalText));
                    if ($finalText === '') {
                        $finalText = Lang::t('chat.model_failed', ['msg' => $e->getMessage()]);
                    }
                }
            }

            // --- Cleanup of the download links written by the model ---
            // The model does not know the real URL of the generated files (the
            // unique ID only exists after the synthesis): any /api/fichiers/
            // link it produces is hallucinated or expired (e.g. ID reused from
            // the conversation history). The line is removed; the
            // official link is added just below, once.
            $finalText = (string) preg_replace('/^[^\n]*\/api\/fichiers\/[^\n]*$/m', '', $finalText);
            $finalText = (string) preg_replace('/\n{3,}/', "\n\n", $finalText);
            $finalText = trim($finalText);

            // --- Download links of the generated files (at the end of the message) ---
            // Guarantees the link is present in the saved text (persists
            // on conversation reload), regardless of the model.
            foreach ($fichiersGenere as $fichierGenere) {
                $urlFichier = (string) ($fichierGenere['url'] ?? '');
                if ($urlFichier !== '' && !str_contains($finalText, $urlFichier)) {
                    $nomFichier = (string) ($fichierGenere['nom'] ?? 'fichier');
                    $finalText = rtrim($finalText)
                        . "\n\n" . Lang::t('chat.file_generated_link', ['nom' => $nomFichier, 'url' => $urlFichier]);
                }
            }

            if ($thinkingSynthesis !== '') {
                sseSend('thinking', ['texte' => $thinkingSynthesis]);
            }
            sseSend('delta', ['texte' => $finalText]);
            if ($responseParts !== []) {
                sseSend('pieces_jointes', ['pieces' => $responseParts]);
            }
            $msgIdAsst = null;
            if ($persistent) {
                $duration = $requestStart > 0 ? round(microtime(true) * 1000 - $requestStart, 1) : null;
                $metaMsg = ['duree_ms' => $duration, 'raisonnement' => $userLevel ?? ''];
                if ($thinkingSynthesis !== '') {
                    $metaMsg['thinking'] = $thinkingSynthesis;
                }
                $metadata = json_encode($metaMsg, JSON_UNESCAPED_UNICODE);
                Conversations::addMessage($convId, $userId, 'assistant', $finalText, $responseParts, '', $metadata);
                $msgIdAsst = (int) Database::pdo()->lastInsertId();
            }
            $duration = $requestStart > 0 ? round(microtime(true) * 1000 - $requestStart, 1) : null;
            sseSend('fin', ['conversation_id' => $convId, 'texte' => $finalText, 'message_id' => $msgIdAsst, 'duree_ms' => $duration, 'thinking' => $thinkingSynthesis]);
        } else {
            // --- Direct response (streaming) ---
            sseSend('etape', ['texte' => Lang::t('chat.step_generation')]);
            $text = '';
            $thinking = ''; // thinking content (thinking models), streamed live
            $arrete = false;
            try {
                $text = $llm->completion_stream($llmMessages, function (string $delta) {
                    sseSend('delta', ['texte' => $delta]);
                }, $userLevel, function (string $delta) use (&$thinking) {
                    $thinking .= $delta;
                    sseSend('thinking', ['texte' => $delta]);
                });
            } catch (RequestAbortedException $e) {
                // Stop by the user: keep the partial text.
                $text = $e->getPartiel();
                $arrete = true;
            } catch (\Throwable $e) {
                sseSend('erreur', ['message' => Lang::t('chat.streaming_error', ['msg' => $e->getMessage()])]);
                $text = Lang::t('chat.generation_error');
            }
            if ($arrete) {
                // Partial text + marker (identical to the client display).
                $text = ($text === '' ? '' : $text . "\n\n") . MARQUEUR_ARRET;
            }
            $msgIdAsst = null;
            if ($persistent) {
                $duration = $requestStart > 0 ? round(microtime(true) * 1000 - $requestStart, 1) : null;
                $metaMsg = ['duree_ms' => $duration, 'raisonnement' => $userLevel ?? ''];
                if ($thinking !== '') {
                    $metaMsg['thinking'] = $thinking;
                }
                $metadata = json_encode($metaMsg, JSON_UNESCAPED_UNICODE);
                Conversations::addMessage($convId, $userId, 'assistant', $text, [], '', $metadata);
                $msgIdAsst = (int) Database::pdo()->lastInsertId();
            }
            if (!$arrete) {
                // On stop, the client is already gone: the fin event
                // would serve no one.
                $duration = $requestStart > 0 ? round(microtime(true) * 1000 - $requestStart, 1) : null;
                sseSend('fin', ['conversation_id' => $convId, 'texte' => $text, 'message_id' => $msgIdAsst, 'duree_ms' => $duration, 'thinking' => $thinking]);
            }
        }
    } catch (RequestAbortedException $e) {
        // Stop during the tools / synthesis phase: no text has yet
        // been emitted. The marker is saved to keep the history
        // consistent with what the client displayed.
        if ($persistent) {
            Conversations::addMessage($convId, $userId, 'assistant', MARQUEUR_ARRET, [], '', '');
        }
    } catch (\Throwable $e) {
        sseSend('erreur', ['message' => $e->getMessage()]);
    } finally {
        Heartbeat::stop();
    }

    // Cleanup of the chunked upload after processing.
    if ($uploadIdToClean !== '') {
        UploadChunks::clean($uploadIdToClean);
    }

    // Removal of the stop file (in all cases).
    if ($idDemande !== '') {
        @unlink(cheminFichierStop($idDemande));
    }

    exit;
}

/**
 * Route: POST /api/stop — Requests the stop of an in-flight chat request.
 *
 * The client generates a random identifier on send (demande_id, sent
 * in the body of /api/chat); knowing it here is the stop capability.
 * The created file is seen by the worker handling the request (the workers
 * PHP share no memory). Idempotent: a double stop or a stop after
 * the end of the request has no effect (file cleaned up on the next chat).
 */
function routeStop(array $in): never
{
    $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($in['demande_id'] ?? ''));
    if ($id === '') {
        json_err(Lang::t('api.missing_request_id'), 400);
    }
    // Format imposed by the client ('h_' + random base36): everything else
    // is rejected to avoid creating useless orphan files.
    if (!preg_match('/^h_[a-z0-9]{5,30}$/', $id)) {
        json_err(Lang::t('api.invalid_request_id'), 400);
    }
    $fichier = cheminFichierStop($id);
    if (!is_file($fichier)) {
        file_put_contents($fichier, (string) time(), LOCK_EX);
    }
    json_out(['ok' => true]);
}

// ---------------------------------------------------------------------------
// Routage API
// ---------------------------------------------------------------------------

function routeApi(Config $conf, string $methode, string $path): never
{
    $parts = pathSegments($path);
    $ressource = $parts[1] ?? '';
    $sous      = $parts[2] ?? '';
    // Full sub-path (multiple segments), needed for routes
    // of the /api/fichiers/{id}/{nom} type.
    $sousComplet = implode('/', array_slice($parts, 2));
    $in        = ($methode === 'POST' || $methode === 'PUT') ? readJson() : [];

    // Locale for the whole request (explicit `lang` parameter >
    // Accept-Language header > French fallback).
    Lang::detect($_POST['lang'] ?? $_GET['lang'] ?? '', $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');

    // Current user WITHOUT forcing authentication (null if anonymous or
    // not connected). The public routes below must stay accessible
    // without a session (otherwise the login page could not load).
    $user = Auth::currentUser();

    // --- Rate limiting (brute force) on login/register, per IP. ---
    // Note: REMOTE_ADDR is the reverse-proxy IP behind one (limits then
    // apply to all users); fine for a direct Apache deployment.
    if ($conf->getbool('rate_limit', 'enable', true)) {
        $limits = [
            'login'    => [10, 15 * 60], // 10 hits / 15 min
            'register' => [5, 3600],     // 5 hits / hour
        ];
        if (isset($limits[$ressource]) && $methode === 'POST') {
            [$max, $window] = $limits[$ressource];
            $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
            $result = RateLimiter::hit("{$ressource}:$ip", $max, $window);
            if (!$result['allowed']) {
                header('Retry-After: ' . $result['retryAfter']);
                json_err(Lang::t('api.too_many_attempts'), 429);
            }
        }
    }

    // --- Public routes (accessible without a session) ---
    if ($ressource === 'login' && $methode === 'POST') {
        routeLogin($conf, $in);
    }
    if ($ressource === 'register' && $methode === 'POST') {
        routeRegister($conf, $in);
    }
    if ($ressource === 'logout' && $methode === 'POST') {
        routeLogout($conf);
    }
    if ($ressource === 'me' && $methode === 'GET') {
        routeMe($conf);
    }
    if ($ressource === 'password' && $methode === 'POST') {
        routePassword($conf, $in);
    }
    if ($ressource === 'oidc' && $sous === 'start' && $methode === 'GET') {
        routeOidcStart($conf);
    }
    if ($ressource === 'config' && $methode === 'GET') {
        routeConfig($conf, $user);
    }
    // LLM reachability for the client's header indicator (public, polled
    // every 30 s by the SPA).
    if ($ressource === 'llm_status' && $methode === 'GET') {
        json_out(['up' => Llm::serverUp($conf)]);
    }
    // Public share payload (no session): /api/share/{token}.
    if ($ressource === 'share' && $methode === 'GET' && $sous !== '') {
        routeShareJson($sous);
    }

    // --- Protected routes: authentication required in userpass mode ---
    // (in none mode, returns null = anonymous and continues)
    $requiredUser = userIfRequired($conf);
    if ($requiredUser === null && authMode($conf) === 'userpass') {
        json_err(Lang::t('api.auth_required'), 401);
    }
    if ($ressource === 'profile' && $methode === 'PUT') {
        routeProfile($conf, $in);
    }

    // --- System config (admin only) ---
    if ($ressource === 'admin' && $sous === 'config') {
        if ($requiredUser === null || !$requiredUser['is_admin']) {
            json_err(Lang::t('api.forbidden'), 403);
        }
        if ($methode === 'GET') {
            routeConfigAdminGet($conf);
        }
        if ($methode === 'POST') {
            routeConfigAdminSave($in);
        }
    }

    // --- Protected routes: authentication required in userpass mode ---
    // (in none mode, returns null = anonymous and continues)
    $requiredUser = userIfRequired($conf);

    // --- Conversations ---
    if ($ressource === 'conversations') {
        // Share sub-route: /api/conversations/{id}/share (GET/POST/DELETE).
        if (($parts[3] ?? '') === 'share') {
            routeConversationShare($conf, $methode, $requiredUser, (int) $sous);
        }
        if ($methode === 'GET' && $sous === '') {
            routeConversationsList($conf, $requiredUser);
        }
        if ($methode === 'POST' && $sous === '') {
            routeConversationsCreate($conf, $requiredUser, $in);
        }
        if ($methode === 'GET' && $sous !== '') {
            routeConversationsLoad($conf, $requiredUser, (int) $sous);
        }
        if ($methode === 'PUT' && $sous !== '') {
            routeConversationsUpdate($conf, $requiredUser, (int) $sous, $in);
        }
        if ($methode === 'DELETE' && $sous !== '') {
            routeConversationsDelete($conf, $requiredUser, (int) $sous);
        }
    }

    // --- Amphores ---
    if ($ressource === 'amphores') {
        if ($methode === 'GET' && $sous === '') {
            routeAmphoresList($conf, $requiredUser);
        }
        if ($methode === 'POST' && $sous === '') {
            routeAmphoresCreate($conf, $requiredUser, $in);
        }
        if ($methode === 'PUT' && $sous !== '') {
            routeAmphoresUpdate($conf, (string) $sous, $in);
        }
        if ($methode === 'DELETE' && $sous !== '') {
            routeAmphoresDelete($conf, (string) $sous);
        }
    }

    // --- Users (admin) ---
    if ($ressource === 'users') {
        if ($methode === 'GET' && $sous === '') {
            routeUsersList($conf);
        }
        if ($methode === 'POST' && $sous === '') {
            routeUsersCreate($conf, $in);
        }
        if ($methode === 'PUT' && $sous !== '') {
            routeUsersUpdate($conf, (int) $sous, $in);
        }
    }

    // --- SSH (personal key, per-user) ---
    if ($ressource === 'ssh') {
        if ($requiredUser === null) {
            json_err(Lang::t('api.auth_required'), 401);
        }
        if ($methode === 'GET' && $sous === 'status') {
            routeSshStatus($conf, $requiredUser);
        }
        if ($methode === 'POST' && $sous === 'register') {
            routeSshRegister($conf, $requiredUser, $in);
        }
        if ($methode === 'POST' && $sous === 'delete') {
            routeSshDelete($conf, $requiredUser);
        }
        if ($methode === 'POST' && $sous === 'unlock') {
            routeSshUnlock($conf, $requiredUser, $in);
        }
    }

    // --- Chat (SSE) — never return to the router (headers already sent) ---
    if ($ressource === 'chat' && $methode === 'POST') {
        routeChat($conf, $requiredUser);
        exit;
    }

    // --- Stop of an in-flight request (stop button) ---
    if ($ressource === 'stop' && $methode === 'POST') {
        routeStop($in);
    }

    // --- TTS ---
    if ($ressource === 'tts' && $methode === 'POST') {
        routeTts($conf, $in);
    }

    // --- Voice dictation (micro recording -> whisper.cpp) ---
    if ($ressource === 'dictation' && $methode === 'POST') {
        routeDictation($conf);
    }

    // --- Upload par chunks ---
    if ($ressource === 'upload') {
        if ($methode === 'POST' && $sous === 'chunk') {
            routeUploadChunk($conf, $in);
        }
        if ($methode === 'POST' && $sous === 'assemble') {
            routeUploadAssemble($conf, $in);
        }
        if ($methode === 'POST' && $sous === 'clean') {
            routeUploadClean($conf, $in);
        }
    }

    // --- Download of generated files ---
    if ($ressource === 'fichiers' && $methode === 'GET') {
        routeDownloadFichier($conf, $sousComplet);
    }

    json_err(Lang::t('api.unknown_route', ['methode' => $methode, 'path' => $path]), 404);
}

// ---------------------------------------------------------------------------
// Routes d'upload par chunks
// ---------------------------------------------------------------------------

/** Route: POST /api/upload/chunk — Receives a file chunk. */
function routeUploadChunk(Config $conf, array $in): never
{
    // Clean up expired uploads
    UploadChunks::cleanExpired();

    // The parameters come from $_POST (filled automatically by PHP for multipart/form-data)
    $uploadId = (string) ($_POST['upload_id'] ?? '');
    $index = (int) ($_POST['index'] ?? -1);
    $nom = basename((string) ($_POST['nom'] ?? ''));
    $mime = (string) ($_POST['mime'] ?? 'application/octet-stream');
    $taille = (int) ($_POST['taille'] ?? 0);

    if ($uploadId === '' || $index < 0 || $nom === '' || $nom === '.' || $nom === '..' || str_contains($nom, "\0") || $taille <= 0) {
        json_err(Lang::t('upload.params_missing'), 400);
    }

    // Read the raw chunk (the multipart request body)
    $ct = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
    if (stripos($ct, 'multipart/form-data') !== false) {
        if (empty($_FILES['chunk']) || ($_FILES['chunk']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            json_err(Lang::t('upload.chunk_missing'), 400);
        }
        $tmpChunk = $_FILES['chunk']['tmp_name'];
        if (!is_string($tmpChunk) || $tmpChunk === '') {
            json_err(Lang::t('upload.chunk_missing'), 400);
        }
        if (!is_file($tmpChunk)) {
            json_err(Lang::t('upload.chunk_temp_not_found'), 500);
        }
        $fpTmp = fopen($tmpChunk, 'rb');
        if ($fpTmp === false) {
            json_err(Lang::t('upload.chunk_temp_open_failed'), 500);
        }
        $donneesChunk = stream_get_contents($fpTmp);
        if ($donneesChunk === false) {
            fclose($fpTmp);
            json_err(Lang::t('upload.chunk_read_failed'), 500);
        }
        fclose($fpTmp);
    } else {
        $donneesChunk = file_get_contents('php://input');
    }

    $resultat = UploadChunks::receiveChunk($uploadId, $index, $nom, $mime, $taille, $donneesChunk);
    json_out($resultat);
}

/** Route: POST /api/upload/assemble — Reassembles the chunks into a file. */
function routeUploadAssemble(Config $conf, array $in): never
{
    $uploadId = (string) ($in['upload_id'] ?? '');
    if ($uploadId === '') {
        json_err(Lang::t('upload.upload_id_required'), 400);
    }

    $resultat = UploadChunks::reassemble($uploadId);
    if ($resultat['status'] !== 'ok') {
        json_err($resultat['message'] ?? Lang::t('upload.assembly_error'), 400);
    }
    json_out($resultat);
}

/** Route: POST /api/upload/clean — Deletes an upload after processing. */
function routeUploadClean(Config $conf, array $in): never
{
    $uploadId = (string) ($in['upload_id'] ?? '');
    if ($uploadId === '') {
        json_err(Lang::t('upload.upload_id_required'), 400);
    }

    UploadChunks::clean($uploadId);
    json_out(['message' => Lang::t('upload.deleted')]);
}

/** Route: GET /api/fichiers/{idUnique}/{nom} — Serves a generated file with access control. */
function routeDownloadFichier(Config $conf, string $sous): never
{
    // Parse the URL: /{idUnique}/{nom} (segments percent-encoded when
    // the URL was generated → to decode before use)
    $parts = explode('/', trim($sous, '/'));
    if (count($parts) < 2) {
        json_err(Lang::t('file.invalid_url'), 400);
    }
    $idUnique = basename(rawurldecode((string) ($parts[0] ?? '')));
    $nomFichier = basename(rawurldecode((string) ($parts[1] ?? '')));

    if ($idUnique === '' || $nomFichier === '') {
        json_err(Lang::t('file.invalid_url'), 400);
    }

    $repertoireGen = __DIR__ . '/data/generated_files';
    $cheminFichier = $repertoireGen . '/' . $idUnique . '_' . $nomFichier;
    $cheminMeta = $cheminFichier . '.meta';

    if (!is_file($cheminFichier) || !is_file($cheminMeta)) {
        json_err(Lang::t('file.not_found'), 404);
    }

    try {
        // Check authentication
        $user = Auth::currentUser();
        if ($user === null) {
            json_err(Lang::t('api.auth_required'), 401);
        }

        // Check the access metadata
        $meta = json_decode((string) file_get_contents($cheminMeta), true);
        if (!is_array($meta) || empty($meta['user_id']) || empty($meta['conversation_id'])) {
            json_err(Lang::t('file.metadata_not_found'), 403);
        }

        // Check that the user is the owner
        if ((int) $meta['user_id'] !== (int) $user['id']) {
            json_err(Lang::t('file.forbidden'), 403);
        }

        // Check that the conversation exists and belongs to the user
        $conv = Conversations::load((int) $meta['conversation_id'], (int) $user['id']);
        if ($conv === null) {
            json_err(Lang::t('file.conversation_not_found'), 403);
        }
    } catch (\Throwable $e) {
        json_err(Lang::t('file.verification_failed', ['msg' => $e->getMessage()]), 500);
    }

    // Serve the file
    $mime = $meta['mime'] ?? mime_content_type($cheminFichier);
    $taille = filesize($cheminFichier);

    header('Content-Type: ' . $mime);
    // ASCII fallback name + UTF-8 name (RFC 5987) for accents.
    $filenameAscii = preg_replace('/[^\x20-\x7E]/', '_', $nomFichier);
    header('Content-Disposition: attachment; filename="' . $filenameAscii . '"; filename*=UTF-8\'\'' . rawurlencode($nomFichier));
    header('Content-Length: ' . (string) $taille);
    header('Cache-Control: private');
    readfile($cheminFichier);
    exit;
}

// ---------------------------------------------------------------------------
// Static files + SPA serving
// ---------------------------------------------------------------------------

/** MIME types for the SPA assets. */
function staticMime(string $path): string
{
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    return [
        'html' => 'text/html; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'js' => 'text/javascript; charset=utf-8',
        'mjs' => 'text/javascript; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'map' => 'application/json; charset=utf-8',
    ][$ext] ?? 'application/octet-stream';
}

/** Serves a file from public/ or the SPA (index.html) as a last resort. */
function serveSpa(string $path, string $base = ''): never
{
    $public = __DIR__ . '/public';
    $publicReel = realpath($public) ?: $public;

    if ($path !== '/' && $path !== '/index.html') {
        $cible = realpath($public . $path);
        if ($cible !== false
            && str_starts_with($cible, $publicReel . DIRECTORY_SEPARATOR)
            && is_file($cible)
        ) {
            header('Content-Type: ' . staticMime($cible));
            header('Content-Length: ' . (string) filesize($cible));
            readfile($cible);
            exit;
        }
    }
    // SPA: all unknown routes fall back to index.html.
    // The <base> tag makes the page's relative URLs (assets, api/…)
    // resolve against the app root, whatever the hosting depth.
    $html = (string) file_get_contents($publicReel . '/index.html');
    $remplace = 0;
    $html = str_replace(
        '<head>',
        "<head>\n  <base href=\"" . htmlspecialchars($base . '/', ENT_QUOTES) . '" />',
        $html,
        $remplace
    );
    header('Content-Type: text/html; charset=utf-8');
    echo $html;
    exit;
}

/**
 * Route: GET /share/{token} — public page of a shared conversation
 * (view-only, no session required). Serves a minimal HTML page that
 * loads share.js (fetching /api/share/{token}). Unknown or revoked
 * token: a generic 404 page (no information leakage between the two
 * cases).
 */
function routeSharePage(string $base, string $token): never
{
    $locale = Lang::detect($_GET['lang'] ?? '', $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
    $valide = Shares::loadByToken($token) !== null;
    header('Cache-Control: no-store');
    $html = $valide ? sharePageHtml($locale) : sharePageHtml404($locale);
    // The <base> tag makes the page's relative URLs (assets, api/…)
    // resolve against the app root, whatever the hosting depth.
    $remplace = 0;
    $html = str_replace(
        '<head>',
        "<head>\n  <base href=\"" . htmlspecialchars($base . '/', ENT_QUOTES) . '" />',
        $html,
        $remplace
    );
    http_response_code($valide ? 200 : 404);
    header('Content-Type: text/html; charset=utf-8');
    echo $html;
    exit;
}

/** Read-only share page (valid token). The transcript is rendered by share.js. */
function sharePageHtml(string $locale): string
{
    $titre = htmlspecialchars(Lang::t('share.page_title'), ENT_QUOTES);
    return '<!DOCTYPE html>
<html lang="' . $locale . '">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>' . $titre . '</title>
  <link rel="stylesheet" href="assets/hermes.css" />
  <link rel="icon" href="data:image/svg+xml,<svg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 100 100\'><text y=\'.9em\' font-size=\'90\'>📜</text></svg>" />
  <script src="assets/i18n/i18n.js"></script>
  <script src="assets/i18n/fr.js"></script>
  <script src="assets/i18n/loader.js"></script>
</head>
<body class="share-body">
  <main class="share-page">
    <header class="share-header">
      <div class="share-logo">📜</div>
      <div class="share-header-text">
        <h1 data-i18n="share.page_title">' . $titre . '</h1>
        <span class="share-badge" data-i18n="share.view_only">' . htmlspecialchars(Lang::t('share.view_only'), ENT_QUOTES) . '</span>
      </div>
    </header>
    <div class="share-conv" id="share-conv">
      <h2 class="share-conv-title" id="share-conv-title"></h2>
      <div class="share-conv-date" id="share-conv-date"></div>
    </div>
    <div class="chat-messages share-messages" id="share-messages">
      <div class="share-loading" data-i18n="share.loading">' . htmlspecialchars(Lang::t('share.loading'), ENT_QUOTES) . '</div>
    </div>
  </main>
  <!-- Fin de body : le DOM est prêt quand share.js démarre (même pour
       la locale fr, dont le dictionnaire est statique et dont le boot
       i18n est donc synchrone au parse du script). md.js précède
       share.js (esc/mdInline/renderMarkdown). -->
  <script src="assets/md.js"></script>
  <script src="assets/share.js"></script>
</body>
</html>';
}

/** Generic 404 page (unknown or revoked token) — no JavaScript needed. */
function sharePageHtml404(string $locale): string
{
    $titre = htmlspecialchars(Lang::t('share.page_not_found'), ENT_QUOTES);
    return '<!DOCTYPE html>
<html lang="' . $locale . '">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>' . $titre . '</title>
  <link rel="stylesheet" href="assets/hermes.css" />
  <link rel="icon" href="data:image/svg+xml,<svg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 100 100\'><text y=\'.9em\' font-size=\'90\'>📜</text></svg>" />
</head>
<body class="share-body">
  <div class="share-404">
    <div class="share-404-icon">🔒</div>
    <h1>' . $titre . '</h1>
    <p>' . htmlspecialchars(Lang::t('share.page_not_found_detail'), ENT_QUOTES) . '</p>
  </div>
</body>
</html>';
}

// ---------------------------------------------------------------------------
// Entry point
// ---------------------------------------------------------------------------

/**
 * Base path of the app within the domain: '' when hosted at the domain
 * root, '/hermes-php' when hosted at https://example.com/hermes-php/.
 * Priority: [web] base_path setting (explicit override, e.g. behind a
 * proxy that strips the prefix), otherwise auto-detected from SCRIPT_NAME.
 * Returned normalized: '' or '/…' (no trailing slash).
 */
function appBasePath(Config $conf): string
{
    $fromConf = trim($conf->get('web', 'base_path', ''));
    if ($fromConf !== '' && preg_match('#^(/[^/]+)+/?$#', $fromConf)) {
        $base = $fromConf;
    } else {
        $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php');
        if (preg_match('#^(.*?)/(api/(?!index\.php$).+|oidc/callback|share/[a-f0-9]{32})$#', $script, $m)) {
            $base = $m[1];
        } else {
            $base = dirname($script);
        }
    }
    $base = rtrim($base, '/');
    if ($base !== '' && !str_starts_with($base, '/')) {
        $base = '/' . $base;
    }
    return $base;
}

function main(): void
{
    securityHeaders();
    $conf = getHermesConfig();
    // Effective limit for the text injected into the LLM context (config).
    Upload::setContextLimit($conf->getint('web', 'limite_contexte_fichier', Upload::CONTEXT_LIMIT));
    $base = appBasePath($conf);
    $path = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    // Strip the base path (border-checked, so /hermes-php-evil is not
    // mistaken for the base) so routing sees /api/…, /oidc/callback, …
    if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
        $path = substr($path, strlen($base)) ?: '/';
    }
    $methode = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    // Callback OIDC (hors /api).
    if ($path === '/oidc/callback') {
        routeOidcCallback($conf, $base);
    }

    // Public share page (view-only, no session): /share/{token}.
    if (preg_match('#^/share/([a-f0-9]{32})$#', $path, $mShare)) {
        routeSharePage($base, $mShare[1]);
    }

    // API.
    if (str_starts_with($path, '/api/')) {
        routeApi($conf, $methode, $path);
    }

    // SPA / static files.
    serveSpa($path, $base);
}

main();
