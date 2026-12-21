<?php
/**
 * LLM client
 * ==========================
 * HTTP client for a local LLM (llama.cpp, OpenAI-compatible API).
 *
 * Mirrors the behavior of the Python version:
 *  - reasoning level parameters added to the request body
 *    (both common conventions, unrecognized parameters being
 *    ignored by the server: reasoning_effort + chat_template_kwargs);
 *  - if the server rejects these parameters, retries without them;
 *  - non-streaming for calls with tools, SSE streaming for the
 *    final response without tools.
 */

declare(strict_types=1);

namespace Hermes;

class Llm
{
    /** Recognized reasoning levels (like the Python version). */
    public const LEVELS = ['none', 'minimal', 'low', 'medium', 'high', 'xhigh'];

    private Config $conf;
    private string $base_url;
    private string $api_key;
    private string $model;
    private int $max_tokens;
    private float $temperature;
    private string $reasoningLevel;
    /** @var callable():bool|null */
    private $checkStop;

    /**
     * @param callable():bool|null $checkStop checked during LLM calls
     *        (stop button / closed tab); if true, the transfers are killed
     *        and RequestAbortedException is raised.
     */
    public function __construct(Config $conf, ?callable $checkStop = null)
    {
        $this->conf = $conf;
        $this->checkStop = $checkStop;
        $this->base_url = rtrim($conf->get('llm', 'base_url'), '/');
        $this->api_key = $conf->get('llm', 'api_key', '');
        $this->model = $conf->get('llm', 'model');
        $this->max_tokens = $conf->getint('llm', 'max_tokens', 2048);
        $this->temperature = $conf->getfloat('llm', 'temperature', 0.7);
        $this->reasoningLevel = strtolower(trim($conf->get('llm', 'raisonnement', '')));
    }

    public function infos(): array
    {
        return [
            'model' => $this->model,
            'base_url' => $this->base_url,
            'whisper_url' => $this->conf->get('whisper', 'base_url'),
            'temperature' => $this->temperature,
            'max_tokens' => $this->max_tokens,
        ];
    }

    /**
     * Probe the LLM server once per request: GET /props at the server
     * root (not under the /v1 API prefix). The server counts as up when
     * it answers with any HTTP status; connection error or timeout
     * counts as down. Memoized so a dead LLM costs at most one short
     * HTTP call per request, no matter how many callers there are.
     *
     * @return array{0:bool,1:mixed} [up, decoded body or null]
     */
    private static function probeProps(Config $conf): array
    {
        static $probe = null;
        if ($probe !== null) {
            return $probe;
        }
        try {
            $root = preg_replace('#/v1$#', '', rtrim($conf->get('llm', 'base_url'), '/'));
            [$status, $decoded] = Http::request('GET', $root . '/props', null, 3);
            $probe = [true, $decoded];
        } catch (\Throwable) {
            // Unreachable server (connection error / timeout): down.
            $probe = [false, null];
        }
        return $probe;
    }

    /**
     * Detect the running model name via the standard /v1/models endpoint
     * (OpenAI-compatible API). Memoized per request.
     * Returns null when the server is unreachable or the response has no
     * models.
     */
    public static function detectedModelName(Config $conf): ?string
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        try {
            $root = preg_replace('#/v1$#', '', rtrim($conf->get('llm', 'base_url'), '/'));
            [$status, $decoded] = Http::request('GET', $root . '/v1/models', null, 3);
            if ($status === 200 && is_array($decoded) && isset($decoded['data'][0]['id'])) {
                $cache = trim((string) $decoded['data'][0]['id']);
            } else {
                // Fallback: try without /v1 prefix (some servers expose /models).
                [$status, $decoded] = Http::request('GET', $root . '/models', null, 3);
                if ($status === 200 && is_array($decoded) && isset($decoded['data'][0]['id'])) {
                    $cache = trim((string) $decoded['data'][0]['id']);
                }
            }
        } catch (\Throwable) {
            // Unreachable server: no model name.
        }
        return $cache;
    }

    /**
     * Whether the LLM server is reachable (answers to any HTTP request).
     * Drives the client's "LLM down" header indicator.
     */
    public static function serverUp(Config $conf): bool
    {
        return self::probeProps($conf)[0];
    }

    /**
     * Reasoning levels the LLM server actually accepts, as reported by
     * GET /props → chat_template_caps.reasoning_effort_levels (llama.cpp
     * b129xx+). 'none' is always prepended: every template accepts it
     * (thinking off).
     *
     * Returns [] when the server is unreachable, too old (no caps), or
     * reports no levels — callers then fall back to self::LEVELS.
     *
     * @return list<string>
     */
    public static function supportedLevels(Config $conf): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        // [] both as the default (server unreachable / no caps → callers
        // fall back to self::LEVELS) and as a memo of a failed lookup.
        $cache = [];
        [$up, $decoded] = self::probeProps($conf);
        if ($up && is_array($decoded)) {
            $levels = $decoded['chat_template_caps']['reasoning_effort_levels'] ?? null;
            if (is_array($levels)) {
                $levels = array_values(array_filter(array_map(
                    static fn ($l): string => strtolower(trim((string) $l)),
                    $levels
                ), static fn (string $l): bool => $l !== ''));
                if ($levels !== []) {
                    $cache = array_values(array_unique(array_merge(['none'], $levels)));
                }
            }
        }
        return $cache;
    }

    /**
     * Clamps a reasoning level to the closest one the server supports
     * (canonical order none < minimal < low < medium < high < xhigh;
     * ties go to the higher level). No-op when the server reports no
     * caps (self::supportedLevels() === []).
     */
    private function clampToSupported(string $level): string
    {
        $supported = self::supportedLevels($this->conf);
        if ($supported === [] || in_array($level, $supported, true)) {
            return $level;
        }
        $rank = array_flip(self::LEVELS); // level => rank (0-based)
        $rankOf = static fn (string $l): int => $rank[$l] ?? count($rank);
        $best = $level;
        $bestDist = PHP_INT_MAX;
        foreach ($supported as $candidate) {
            $dist = abs($rankOf($candidate) - $rankOf($level));
            if ($dist < $bestDist || ($dist === $bestDist && $rankOf($candidate) > $rankOf($best))) {
                $best = $candidate;
                $bestDist = $dist;
            }
        }
        return $best;
    }

    /**
     * Reasoning level parameters to attach to the request body,
     * according to [llm] reasoning (fixed value) or the user's choice
     * (mode "user"). Returns [] if no level is configured.
     *
     * @return array<string,mixed>
     */
    public function extraReasoning(?string $niveauUser = null): array
    {
        $niveau = $this->reasoningLevel === 'user'
            ? ($niveauUser ?? 'medium')
            : $this->reasoningLevel;
        if (!in_array($niveau, self::LEVELS, true)) {
            return [];
        }
        // Never send a level the server's chat template rejects (HTTP 400):
        // clamp to the closest supported one when the caps are known.
        $niveau = $this->clampToSupported($niveau);
        // chat_template_kwargs effort: the level itself when the template
        // advertises it, else the nearest value gpt-oss-style templates
        // accept (low / medium / high only).
        $supported = self::supportedLevels($this->conf);
        $effort_template = $niveau !== 'none' && in_array($niveau, $supported, true)
            ? $niveau
            : (['none' => 'low', 'minimal' => 'low', 'xhigh' => 'high'][$niveau] ?? $niveau);
        return [
            'reasoning_effort' => $niveau,
            'chat_template_kwargs' => [
                'enable_thinking' => $niveau !== 'none',
                'reasoning_effort' => $effort_template,
            ],
        ];
    }

    /**
     * Non-streaming call (with or without tools).
     *
     * @param list<array<string,mixed>> $messages
     * @param list<array<string,mixed>>|null $outils
     * @param mixed $tool_choice "auto", null, or {"type":"function","function":{"name":...}}
     * @return array<string,mixed> complete message (choices[0].message)
     */
    public function completion(
        array $messages,
        ?array $outils = null,
        $tool_choice = 'auto',
        ?string $userLevel = null,
    ): array {
        $payload = [
            'model' => $this->model,
            'messages' => $messages,
            'max_tokens' => $this->max_tokens,
            'temperature' => $this->temperature,
            'stream' => false,
        ];
        if ($outils !== null) {
            $payload['tools'] = $outils;
            if ($tool_choice !== null) {
                $payload['tool_choice'] = $tool_choice;
            }
        }

        $extra = $this->extraReasoning($userLevel);
        if ($extra !== []) {
            $payload = array_merge($payload, $extra);
            try {
                return $this->create($payload);
            } catch (RequestAbortedException $e) {
                throw $e; // Stop by the user: no new attempt.
            } catch (\Throwable) {
                // The server rejects these parameters: retry without them (rather than crashing).
            }
        }
        return $this->create($payload);
    }

    /**
     * SSE streaming call (final response without tools).
     *
     * @param list<array<string,mixed>> $messages
     * @param callable(string):void $onDelta called for each text fragment
     * @param callable(string):void|null $onReasoning called for each thinking
     *        fragment (thinking models), null to ignore the reasoning
     * @return string complete assembled text
     */
    public function completion_stream(
        array $messages,
        callable $onDelta,
        ?string $niveauUser = null,
        ?callable $onReasoning = null,
    ): string {
        $payload = [
            'model' => $this->model,
            'messages' => $messages,
            'max_tokens' => $this->max_tokens,
            'temperature' => $this->temperature,
            'stream' => true,
        ];
        $extra = $this->extraReasoning($niveauUser);
        if ($extra !== []) {
            $payload = array_merge($payload, $extra);
            try {
                return $this->stream($payload, $onDelta, $onReasoning);
            } catch (RequestAbortedException $e) {
                throw $e; // Stop by the user: no new attempt.
            } catch (\Throwable) {
                // The server rejects these parameters: retry without them.
                $payload = [
                    'model' => $this->model,
                    'messages' => $messages,
                    'max_tokens' => $this->max_tokens,
                    'temperature' => $this->temperature,
                    'stream' => true,
                ];
            }
        }
        return $this->stream($payload, $onDelta, $onReasoning);
    }

    /** Non-streaming POST /chat/completions, returns choices[0].message. */
    private function create(array $payload): array
    {
        $timeout = $this->conf->getint('llm', 'timeout', 600);
        [$status, $decoded, $raw] = Http::request(
            'POST',
            $this->base_url . '/chat/completions',
            $payload,
            $timeout,
            $this->api_key !== '' ? ['Authorization' => 'Bearer ' . $this->api_key] : [],
            null,
            $this->checkStop,
        );
        if (!is_array($decoded) || empty($decoded['choices'])) {
            $detail = is_array($decoded) && isset($decoded['error']['message'])
                ? (string) $decoded['error']['message']
                : mb_substr($raw, 0, 300);
            throw new \RuntimeException(Lang::t('llm.http_error', ['status' => $status, 'detail' => $detail]));
        }
        $message = $decoded['choices'][0]['message'] ?? null;
        if (!is_array($message)) {
            throw new \RuntimeException(Lang::t('llm.malformed_response'));
        }
        return $message;
    }

    /** POST /chat/completions streaming SSE. */
    private function stream(array $payload, callable $onDelta, ?callable $onReasoning = null): string
    {
        $timeout = $this->conf->getint('llm', 'timeout', 600);
        return Http::streamSse(
            $this->base_url . '/chat/completions',
            $this->api_key,
            $payload,
            $timeout,
            $onDelta,
            $this->checkStop,
            $onReasoning,
        );
    }
}
