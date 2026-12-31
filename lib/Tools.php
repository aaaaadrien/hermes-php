<?php
/**
 * Tools
 * ==============================
 * Mirrors the Python module hermes_tools.py: catalog of tools callable by the
 * LLM (weather, wiki, currency, web search, page reading, date, file
 * generation, image generation, audio/video transcription) + TTS.
 *
 * No external dependencies (no Composer):
 *  - HTTP via the in-house curl wrapper (Http);
 *  - DuckDuckGo search via the public HTML endpoint + DOM/regex parsing;
 *  - web page text extraction via DOMDocument;
 *  - transcription via whisper.cpp (API /inference) + system ffmpeg/ffprobe;
 *  - video download via system yt-dlp;
 *  - image / TTS via stablediffusion.cpp / audio.cpp servers (OpenAI API).
 */

declare(strict_types=1);

namespace Hermes;

class Tools
{
    /** Video extensions (converted to audio via ffmpeg before whisper.cpp). */
    private const VIDEO_EXTENSIONS = ['.mp4', '.mkv', '.mov', '.avi', '.webm'];

    /** Audio extensions accepted directly by the measured whisper.cpp server. */
    private const AUDIO_WHISPER_DIRECTES = ['.wav', '.mp3', '.ogg'];

    /** Browser User-Agent for reading web pages. */
    private const USER_AGENT_BROWSER = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/160.0.0.0 Safari/537.36';

    // ------------------------------------------------------------------
    // Outils web
    // ------------------------------------------------------------------

    /** Full weather bulletin for a city (open-meteo). */
    public static function toolWeather(string $city): string
    {
        try {
            $geoUrl = 'https://geocoding-api.open-meteo.com/v1/search'
                . '?name=' . rawurlencode($city) . '&count=1&language=' . Lang::locale() . '&format=json';
            [, $geo] = self::get_json($geoUrl, 5);
            if (!is_array($geo) || empty($geo['results'])) {
                return Lang::t('tools.weather_city_not_found', ['ville' => $city]);
            }
            $lieu = $geo['results'][0];
            $lat = $lieu['latitude'];
            $lon = $lieu['longitude'];

            $meteoUrl = 'https://api.open-meteo.com/v1/forecast'
                . '?latitude=' . $lat . '&longitude=' . $lon
                . '&current=temperature_2m,relative_humidity_2m,weather_code,wind_speed_10m'
                . '&timezone=auto';
            [, $res] = self::get_json($meteoUrl, 5);
            if (!is_array($res) || empty($res['current'])) {
                return Lang::t('tools.weather_failed');
            }
            $d = $res['current'];

            // open-meteo weather codes (localized; unknown codes fall back).
            $cleCode = 'tools.weather_code_' . (int) $d['weather_code'];
            $condition = Lang::existe($cleCode)
                ? Lang::t($cleCode)
                : Lang::t('tools.weather_conditions_variable');
            $pays = (string) ($lieu['country'] ?? '');

            return Lang::t('tools.weather_bulletin', [
                'ville' => (string) $lieu['name'],
                'pays' => $pays,
                'condition' => $condition,
                't' => (string) $d['temperature_2m'],
                'h' => (string) $d['relative_humidity_2m'],
                'v' => (string) $d['wind_speed_10m'],
            ]);
        } catch (\Throwable $e) {
            return Lang::t('tools.weather_failed_detail', ['msg' => $e->getMessage()]);
        }
    }

    /** Wikipedia summary (REST API, localized version). */
    public static function toolWiki(string $topic): string
    {
        $url = 'https://' . Lang::locale() . '.wikipedia.org/api/rest_v1/page/summary/' . rawurlencode(str_replace(' ', '_', $topic));
        try {
            [, $res] = self::get_json($url, 5, ['User-Agent' => 'Linuxtricks/1.0']);
            $text = is_array($res) ? ($res['extract'] ?? '') : '';
            if (!$text) {
                return Lang::t('tools.wiki_page_not_found', ['topic' => $topic]);
            }
            return $text;
        } catch (\Throwable $e) {
            return Lang::t('tools.wiki_error', ['msg' => $e->getMessage()]);
        }
    }

    /** Full content of a Wikipedia page (Action API, plain text). */
    public static function toolWikiFull(string $topic): string
    {
        $url = 'https://' . Lang::locale() . '.wikipedia.org/w/api.php?' . http_build_query([
            'action' => 'query', 'prop' => 'extracts', 'explaintext' => 1,
            'titles' => $topic, 'format' => 'json', 'redirects' => 1,
        ]);
        try {
            [, $data] = self::get_json($url, 5, ['User-Agent' => 'Linuxtricks/1.0']);
            $pages = $data['query']['pages'] ?? [];
            if (!is_array($pages) || $pages === []) {
                return Lang::t('tools.wiki_page_not_found', ['topic' => $topic]);
            }
            $page = reset($pages);
            if (!is_array($page) || isset($page['missing'])) {
                return Lang::t('tools.wiki_page_not_found', ['topic' => $topic]);
            }
            $text = $page['extract'] ?? '';
            if (!$text) {
                return Lang::t('tools.wiki_page_empty', ['topic' => $topic]);
            }
            return $text;
        } catch (\Throwable $e) {
            return Lang::t('tools.wiki_error', ['msg' => $e->getMessage()]);
        }
    }

    /** Real-time currency conversion (open.er-api.com, no key). */
    public static function toolCurrency(float $amount, string $fromCurrency, string $toCurrency): string
    {
        $de = strtoupper($fromCurrency);
        $vers = strtoupper($toCurrency);
        try {
            [, $res] = self::get_json("https://open.er-api.com/v6/latest/$de", 5);
            if (!is_array($res) || ($res['result'] ?? '') !== 'success') {
                return Lang::t('tools.source_currency_unknown', ['devise' => $fromCurrency]);
            }
            $rate = $res['rates'][$vers] ?? null;
            if ($rate === null) {
                return Lang::t('tools.target_currency_unknown', ['devise' => $toCurrency]);
            }
            $result = $amount * (float) $rate;
            return Lang::t('tools.currency_result', [
                'montant' => (string) $amount,
                'de' => $de,
                'resultat' => number_format($result, 2),
                'vers' => $vers,
                'taux' => number_format((float) $rate, 4),
            ]);
        } catch (\Throwable $e) {
            return Lang::t('tools.currency_error', ['msg' => $e->getMessage()]);
        }
    }

    /** Web search via DuckDuckGo (public HTML endpoint, no dependency). */
    public static function toolDuckDuckGo(string $query, int $numResults = 5): string
    {
        $numResults = min(max(1, $numResults), 10);
        $url = 'https://html.duckduckgo.com/html/?q=' . rawurlencode($query);
        try {
            [, , $raw] = Http::request('GET', $url, null, 15, [
                'User-Agent' => self::USER_AGENT_BROWSER,
                'Accept' => 'text/html',
            ]);
            $results = self::ddgParser($raw);
            if ($results === []) {
                return Lang::t('tools.ddg_no_result');
            }
            $results = array_slice($results, 0, $numResults);
            $lines = [Lang::t('tools.ddg_results', ['query' => $query]) . "\n"];
            foreach ($results as $i => $r) {
                $titre = $r['titre'] !== '' ? $r['titre'] : Lang::t('tools.ddg_no_title');
                $lines[] = ($i + 1) . ". **" . $titre . "**\n"
                    . '   ' . Lang::t('tools.ddg_url') . " : {$r['url']}\n"
                    . "   {$r['extrait']}\n";
            }
            return implode("\n", $lines);
        } catch (\Throwable $e) {
            return Lang::t('tools.ddg_error', ['msg' => $e->getMessage()]);
        }
    }

    /**
     * Parses DuckDuckGo HTML into a list of results.
     * @return list<array{titre:string, url:string, extrait:string}>
     */
    private static function ddgParser(string $raw): array
    {
        $results = [];
        if (preg_match_all(
            '/<h2 class="result__title">\s*<a[^>]*href="([^"]+)"[^>]*>(.*?)<\/a>/s',
            $raw, $mTitres, PREG_SET_ORDER
        ) > 0) {
            if (preg_match_all(
                '/<a[^>]*class="result__snippet"[^>]*>(.*?)<\/a>/s',
                $raw, $mExtraits
            ) > 0) {
                $extraits = $mExtraits[1];
            } else {
                $extraits = [];
            }
            foreach ($mTitres as $i => $m) {
                $results[] = [
                    'titre' => self::cleanHtml($m[2]),
                    'url' => self::ddgDecodeUrl($m[1]),
                    'extrait' => isset($extraits[$i]) ? self::cleanHtml($extraits[$i]) : '',
                ];
            }
        }
        return $results;
    }

    /** Decodes the real URL hidden in the DuckDuckGo redirect link. */
    private static function ddgDecodeUrl(string $href): string
    {
        $href = trim($href);
        if ($href === '') {
            return '';
        }
        if (str_starts_with($href, '//')) {
            $href = 'https:' . $href;
        }
        if (str_contains($href, 'duckduckgo.com/l/')) {
            $query = (string) parse_url($href, PHP_URL_QUERY);
            parse_str($query, $params);
            return $params['uddg'] ?? '';
        }
        if (!preg_match('#^https?://#i', $href)) {
            $href = 'https://' . $href;
        }
        return $href;
    }

    /** Strips tags and decodes HTML entities from a fragment. */
    private static function cleanHtml(string $s): string
    {
        $s = strip_tags($s);
        $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = preg_replace('/\s+/u', ' ', $s);
        return trim((string) $s);
    }

    /** Downloads a web page and extracts its main text. */
    public static function toolFetchPage(string $url, int $maxChars = 1024000): string
    {
        $maxChars = min(max(1, $maxChars), 1024000);
        try {
            // SSRF guard: the URL is LLM-controlled, so it is validated
            // before every request (and after every redirect).
            $current = $url;
            $raw = '';
            for ($hop = 0; ; $hop++) {
                self::assertSafeFetchUrl($current);
                [$status, , $raw, $headers] = Http::request('GET', $current, null, 10, [
                    'User-Agent' => self::USER_AGENT_BROWSER,
                    'Accept' => 'text/html,application/xhtml+xml',
                ], null, null, false);
                if (!in_array($status, [301, 302, 303, 307, 308], true)) {
                    break;
                }
                if ($hop >= 3) {
                    throw new \InvalidArgumentException(Lang::t('tools.fetch_too_many_redirects'));
                }
                $location = self::headerValue($headers, 'Location');
                if ($location === '') {
                    throw new \InvalidArgumentException(Lang::t('tools.fetch_redirect_no_location'));
                }
                $current = self::resolveUrl($location, $current);
            }
            $text = self::extractTextHtml($raw);
            $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
            $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;
            $text = trim($text);
            if (mb_strlen($text, 'UTF-8') > $maxChars) {
                $text = mb_substr($text, 0, $maxChars, 'UTF-8')
                    . "\n\n" . Lang::t('tools.fetch_truncated', ['limite' => (string) $maxChars]);
            }
            return $text !== '' ? $text : Lang::t('tools.fetch_empty_page');
        } catch (\Throwable $e) {
            return Lang::t('tools.fetch_error', ['msg' => $e->getMessage()]);
        }
    }

    // ------------------------------------------------------------------
    // SSRF guard (toolFetchPage)
    // ------------------------------------------------------------------

    /**
     * Validates that a URL can safely be fetched from the server.
     * Used by toolFetchPage only: its URL is LLM-controlled, while the
     * other HTTP calls (LLM, Whisper, OIDC...) legitimately target
     * private-network addresses.
     *
     * Rules: http/https only, port 80/443 only, and the host (IP literal
     * or every DNS-resolved address) must not belong to a private,
     * loopback, link-local or otherwise non-public range.
     * Residual risk: DNS rebinding (cURL resolves again at connect time).
     *
     * @throws \InvalidArgumentException when the URL is not safe
     */
    private static function assertSafeFetchUrl(string $url): void
    {
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            throw new \InvalidArgumentException(Lang::t('ssrf.invalid_url', ['url' => $url]));
        }
        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new \InvalidArgumentException(
                Lang::t('ssrf.protocol', ['scheme' => (string) $parts['scheme']])
            );
        }
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if ($port !== 80 && $port !== 443) {
            throw new \InvalidArgumentException(Lang::t('ssrf.port', ['port' => (string) $port]));
        }

        $host = strtolower($parts['host']);
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1); // IPv6 literal
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            self::assertPublicIp($host);
            return;
        }

        // Hostname: every resolved address must be public.
        $ips = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        foreach ($records as $record) {
            if (isset($record['ip'])) {
                $ips[] = $record['ip'];
            }
            if (isset($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }
        if ($ips === []) {
            $fallback = @gethostbynamel($host);
            if (is_array($fallback)) {
                foreach ($fallback as $ip) {
                    if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                        $ips[] = $ip;
                    }
                }
            }
        }
        if ($ips === []) {
            throw new \InvalidArgumentException(Lang::t('ssrf.host_not_found', ['host' => $host]));
        }
        foreach ($ips as $ip) {
            self::assertPublicIp($ip);
        }
    }

    /**
     * Rejects non-public IP addresses: 0.0.0.0/8, 10/8, 127/8,
     * 169.254/16 (cloud metadata), 172.16/12, 192.168/16, ::, ::1,
     * fc00::/7 and fe80::/10 (including IPv4-mapped IPv6).
     *
     * @throws \InvalidArgumentException
     */
    private static function assertPublicIp(string $ip): void
    {
        $addr = @inet_pton($ip);
        if ($addr === false) {
            throw new \InvalidArgumentException(Lang::t('ssrf.invalid_ip', ['ip' => $ip]));
        }
        // IPv4-mapped IPv6 (::ffff:a.b.c.d): check the IPv4 part.
        if (strlen($addr) === 16
            && substr($addr, 0, 10) === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00"
            && substr($addr, 10, 2) === "\xff\xff") {
            self::assertPublicIp(long2ip(substr($addr, 12)));
            return;
        }
        if (strlen($addr) === 4) {
            $n = ip2long($ip);
            $blocked = [
                [ip2long('0.0.0.0'),     0xFF000000], // 0.0.0.0/8
                [ip2long('10.0.0.0'),    0xFF000000], // 10.0.0.0/8
                [ip2long('127.0.0.0'),   0xFF000000], // 127.0.0.0/8
                [ip2long('169.254.0.0'), 0xFFFF0000], // 169.254.0.0/16
                [ip2long('172.16.0.0'),  0xFFF00000], // 172.16.0.0/12
                [ip2long('192.168.0.0'), 0xFFFF0000], // 192.168.0.0/16
            ];
            foreach ($blocked as [$base, $mask]) {
                if (($n & $mask) === $base) {
                    throw new \InvalidArgumentException(Lang::t('ssrf.private_ip', ['ip' => $ip]));
                }
            }
            return;
        }
        // IPv6
        if ($addr === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00"
            || $addr === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x01") {
            throw new \InvalidArgumentException(Lang::t('ssrf.private_ip', ['ip' => $ip]));
        }
        $first = ord($addr[0]);
        if (($first & 0xFE) === 0xFC) { // fc00::/7 (unique local)
            throw new \InvalidArgumentException(Lang::t('ssrf.private_ip', ['ip' => $ip]));
        }
        if (($first & 0xFF) === 0xFE && (ord($addr[1]) & 0xC0) === 0x80) { // fe80::/10 (link-local)
            throw new \InvalidArgumentException(Lang::t('ssrf.private_ip', ['ip' => $ip]));
        }
    }

    /** Extracts a response header value (last occurrence) from raw header lines. */
    private static function headerValue(array $headers, string $name): string
    {
        $value = '';
        foreach ($headers as $line) {
            if (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                if (strcasecmp(trim($k), $name) === 0) {
                    $value = trim($v);
                }
            }
        }
        return $value;
    }

    /** Resolves a (possibly relative) Location value against the base URL. */
    private static function resolveUrl(string $location, string $base): string
    {
        $location = trim($location);
        if ($location === '') {
            throw new \InvalidArgumentException(Lang::t('ssrf.empty_location'));
        }
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $b = parse_url($base);
        if ($b === false || !isset($b['scheme'], $b['host'])) {
            throw new \InvalidArgumentException(Lang::t('ssrf.invalid_base_url'));
        }
        if (str_starts_with($location, '//')) {
            return $b['scheme'] . ':' . $location;
        }
        $origin = $b['scheme'] . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }
        // Relative to the current directory.
        $path = $b['path'] ?? '/';
        $dir = substr($path, 0, (int) strrpos($path, '/') + 1);
        return $origin . $dir . $location;
    }

    /**
     * Extracts the readable text of an HTML document: removes irrelevant
     * elements (scripts, navigation, footers...) then rebuilds
     * the text with line breaks at block elements.
     */
    private static function extractTextHtml(string $html): string
    {
        $dom = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $ok = $dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_use_internal_errors($prev);
        if (!$ok) {
            return '';
        }
        foreach (['script', 'style', 'nav', 'footer', 'header', 'aside', 'form', 'noscript', 'svg', 'iframe', 'button'] as $tag) {
            foreach (iterator_to_array($dom->getElementsByTagName($tag)) as $el) {
                $el->parentNode?->removeChild($el);
            }
        }
        $corps = $dom->getElementsByTagName('body')->item(0) ?? $dom->documentElement;
        if ($corps === null) {
            return '';
        }
        return self::textHtml($corps);
    }

    /** Rebuilds the text of a DOM sub-tree with \n at block elements. */
    private static function textHtml(\DOMNode $node): string
    {
        $blockTags = ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'li', 'tr', 'br',
            'section', 'article', 'header', 'table', 'ul', 'ol', 'blockquote',
            'pre', 'dd', 'dt', 'hr', 'figure', 'figcaption'];
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $out .= $child->nodeValue;
            } elseif ($child instanceof \DOMElement) {
                $out .= self::textHtml($child);
                if (in_array(strtolower($child->tagName), $blockTags, true)) {
                    $out .= "\n";
                }
            }
        }
        return $out;
    }

    /** GET + JSON decoding. @return array{0:int,1:mixed} */
    private static function get_json(string $url, int $timeout, array $headers = []): array
    {
        $h = ['Accept' => 'application/json'];
        foreach ($headers as $k => $v) {
            $h[$k] = $v;
        }
        return Http::request('GET', $url, null, $timeout, $h);
    }

    // ------------------------------------------------------------------
    // Date / time
    // ------------------------------------------------------------------

    /** Local date and time, formatted in the current locale. */
    public static function toolDateTime(): string
    {
        // date('l')/date('F') always return English names (no intl),
        // which are the day/month keys themselves (lowercased).
        return Lang::t('tools.date_format', [
            'jour' => Lang::t('tools.day.' . strtolower(date('l'))),
            'jour_num' => date('d'),
            'mois' => Lang::t('tools.month.' . strtolower(date('F'))),
            'annee' => date('Y'),
            'heure' => date('H:i:s'),
        ]);
    }

    // ------------------------------------------------------------------
    // System command execution (ffmpeg, ffprobe, yt-dlp)
    // ------------------------------------------------------------------

    /**
     * Runs a system command with a timeout.
     * @param list<string> $cmd
     * @return array{0:int, 1:string, 2:string} [code, stdout, stderr]
     */
    private static function execCommand(array $cmd, int $timeout): array
    {
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($cmd, $descriptors, $pipes, null);
        if (!is_resource($proc)) {
            throw new ProcessStartException(Lang::t('process.start_failed'));
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stdout = '';
        $stderr = '';
        $start = microtime(true);
        while (true) {
            Heartbeat::tick(); // keep-alive for the SSE client (no-op outside SSE)
            $status = proc_get_status($proc);
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            if (!$status['running']) {
                $stdout .= (string) stream_get_contents($pipes[1]);
                $stderr .= (string) stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($proc);
                return [$status['exitcode'], $stdout, $stderr];
            }
            if (microtime(true) - $start > $timeout) {
                proc_terminate($proc, 9);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($proc);
                throw new TimeoutException(Lang::t('process.timeout', ['timeout' => (string) $timeout]));
            }
            usleep(50000);
        }
    }

    /** Checks whether a binary is available in the PATH. */
    public static function binaryAvailable(string $nom): bool
    {
        static $cache = [];
        if (!isset($cache[$nom])) {
            $cache[$nom] = (bool) @exec('command -v ' . escapeshellarg($nom) . ' 2>/dev/null', $o, $rc);
        }
        return $cache[$nom];
    }

    // ------------------------------------------------------------------
    // Audio / video transcription (whisper.cpp + ffmpeg + yt-dlp)
    // ------------------------------------------------------------------

    /**
     * Extracts the audio track of a video file and converts it to mono 16 kHz
     * (whisper.cpp format) via ffmpeg. Removes silences and speeds it up slightly.
     * The audio file is left on disk: the caller owns its cleanup.
     * @return array{0:string, 1:string} [chemin_fichier_audio, extension]
     */
    private static function extractAudioFfmpeg(
        ?string $donnees = null,
        string $fileName = 'audio.mp4',
        float $ignoreStart = 0,
        float $ignoreEnd = 0,
        ?string $cheminIn = null,
        string $outputFormat = 'wav',
    ): array {
        $outputFormat = strtolower(trim($outputFormat)) ?: 'wav';
        if (!in_array($outputFormat, ['wav', 'ogg'], true)) {
            $outputFormat = 'wav';
        }

        // If $donnees is an existing file path, use it directly
        if ($cheminIn === null && is_string($donnees) && is_file($donnees)) {
            $cheminIn = $donnees;
        }

        $tempFile = $cheminIn === null;
        if ($cheminIn === null) {
            $suffixe = strtolower('.' . (pathinfo($fileName, PATHINFO_EXTENSION) ?: 'mp4'));
            $tmp = tempnam('/var/tmp', 'hermes_ina_');
            file_put_contents($tmp, (string) $donnees);
            $cheminIn = $tmp . $suffixe;
            rename($tmp, $cheminIn);
        }
        $cheminOut = $cheminIn . '.' . $outputFormat;

        try {
            $cmd = ['ffmpeg', '-y'];
            if ($ignoreStart > 0) {
                $cmd[] = '-ss';
                $cmd[] = (string) $ignoreStart;
            }
            $cmd[] = '-i';
            $cmd[] = $cheminIn;
            if ($ignoreEnd > 0) {
                $dureeTotale = self::fileDurationSeconds($cheminIn);
                $dureeUtile = max($dureeTotale - $ignoreStart - $ignoreEnd, 1);
                $cmd[] = '-t';
                $cmd[] = (string) $dureeUtile;
            }
            $cmd = array_merge($cmd, [
                '-vn', '-ac', '1', '-ar', '16000',
                '-af', 'silenceremove=stop_periods=-1:stop_duration=1:stop_threshold=-40dB,atempo=1.2',
            ]);
            if ($outputFormat === 'ogg') {
                $cmd = array_merge($cmd, ['-c:a', 'libvorbis', '-q:a', '4', '-f', 'ogg', $cheminOut]);
            } else {
                $cmd = array_merge($cmd, ['-f', 'wav', $cheminOut]);
            }

            try {
                [$code, , $stderr] = self::execCommand($cmd, 900);
            } catch (TimeoutException) {
                @unlink($cheminOut);
                throw new TimeoutException(Lang::t('ffmpeg.timeout'));
            }
            if ($code !== 0) {
                @unlink($cheminOut);
                $err = mb_substr($stderr, -500, null, 'UTF-8');
                throw new FfmpegException(Lang::t('ffmpeg.failed', ['err' => $err]));
            }
            return [$cheminOut, $outputFormat];
        } finally {
            if ($tempFile) {
                @unlink($cheminIn);
            }
        }
    }

    /** Duration (seconds) of an audio/video file via ffprobe (0 if unavailable). */
    public static function fileDurationSeconds(string $path): float
    {
        try {
            [, $stdout] = self::execCommand([
                'ffprobe', '-v', 'error',
                '-show_entries', 'format=duration',
                '-of', 'default=noprint_wrappers=1:nokey=1',
                $path,
            ], 60);
            return (float) trim($stdout);
        } catch (\Throwable) {
            return 0.0;
        }
    }

    /**
     * Transcribes an audio file (or the audio track of a video) via whisper.cpp.
     * @param string $donnees binary content of the file, or the path of an
     *        existing file (it is then streamed to whisper from disk, so the
     *        memory footprint stays constant whatever the audio length)
     */
    public static function transcribeAudio(
        string $donnees,
        string $fileName,
        Config $conf,
        float $ignoreStart = 0,
        float $ignoreEnd = 0,
    ): string {
        $fichierTemp = null;
        try {
            $ext = strtolower('.' . (pathinfo($fileName, PATHINFO_EXTENSION) ?: ''));
            // Conversion via ffmpeg if the file is a video, if a partial
            // excerpt is requested, or if the audio format is not accepted
            // directly by the whisper.cpp server (measured: only
            // .wav/.mp3/.ogg passes; .m4a, .flac, .aiff, .webm… must be
            // normalized).
            if (in_array($ext, self::VIDEO_EXTENSIONS, true) || $ignoreStart > 0 || $ignoreEnd > 0
                || !in_array($ext, self::AUDIO_WHISPER_DIRECTES, true)) {
                try {
                    $outputFormat = $conf->get('whisper', 'audio_format', 'wav');
                    [$donnees, $extSortie] = self::extractAudioFfmpeg(
                        $donnees, $fileName, $ignoreStart, $ignoreEnd, null, $outputFormat,
                    );
                    $fileName = pathinfo($fileName, PATHINFO_FILENAME) . '.' . $extSortie;
                    $fichierTemp = $donnees; // converted output: we own it
                } catch (TimeoutException) {
                    return Lang::t('transcription.ffmpeg_timeout');
                } catch (\Throwable $e) {
                    return Lang::t('transcription.ffmpeg_error', ['msg' => $e->getMessage()]);
                }
            }

            // If $donnees is not an existing file path, materialize it into a
            // temp file: the upload to whisper is then streamed from disk by
            // cURL (constant memory, even for long audio).
            if (!is_file($donnees)) {
                $tmp = tempnam('/var/tmp', 'hermes_whs_');
                file_put_contents($tmp, $donnees);
                $suff = strtolower(pathinfo($fileName, PATHINFO_EXTENSION) ?: 'bin');
                $donnees = $tmp . '.' . $suff;
                rename($tmp, $donnees);
                $fichierTemp = $donnees;
            }

            $baseUrl = rtrim($conf->get('whisper', 'base_url', 'http://localhost:8081'), '/');
            $endpoint = $conf->get('whisper', 'endpoint', '/inference');
            $fmt = trim($conf->get('whisper', 'response_format', 'json')) ?: 'json';
            $language = trim($conf->get('whisper', 'language', ''));

            $url = $baseUrl . $endpoint;
            $mime = self::mimeType($fileName);
            $champs = ['response_format' => $fmt];
            if ($language !== '') {
                $champs['language'] = $language;
            }
            try {
                [$status, $decode, $raw] = Http::uploadMultipart(
                    $url, $champs, ['nom' => $fileName, 'contenu' => $donnees, 'mime' => $mime, 'fichier' => 'file'], 1200,
                );
            } catch (NetworkException) {
                return Lang::t('transcription.whisper_unreachable');
            } catch (\Throwable $e) {
                throw $e;
            }
            if ($status >= 400) {
                return Lang::t('transcription.whisper_http_error', ['status' => (string) $status]);
            }

            $text = '';
            if ($fmt === 'json') {
                if (is_array($decode)) {
                    $text = (string) ($decode['text'] ?? $decode['transcription'] ?? '');
                } else {
                    $text = $raw;
                }
            } else {
                $text = $raw;
            }
            $text = trim($text);
            return $text !== '' ? $text : Lang::t('transcription.empty');
        } catch (\Throwable $e) {
            return Lang::t('transcription.error', ['msg' => $e->getMessage()]);
        } finally {
            if ($fichierTemp !== null) {
                @unlink($fichierTemp);
            }
        }
    }

    /** MIME type of a file from its extension. */
    private static function mimeType(string $nom): string
    {
        static $map = [
            '.wav' => 'audio/wav', '.aiff' => 'audio/x-aiff', '.flac' => 'audio/flac',
            '.ogg' => 'audio/ogg', '.mp3' => 'audio/mpeg', '.m4a' => 'audio/mp4',
            '.mp4' => 'video/mp4', '.mkv' => 'video/x-matroska', '.mov' => 'video/quicktime',
            '.avi' => 'video/x-msvideo', '.webm' => 'video/webm',
        ];
        $ext = strtolower('.' . (pathinfo($nom, PATHINFO_EXTENSION) ?: ''));
        return $map[$ext] ?? 'application/octet-stream';
    }

    /** Checks the URL against the [video_url] domaines_autorises whitelist. */
    public static function allowedVideoUrl(string $url, Config $conf): bool
    {
        $raw = $conf->get('video_url', 'domaines_autorises', '');
        $domains = array_values(array_filter(array_map(
            fn ($d) => strtolower(trim($d)),
            explode(',', $raw)
        )));
        if (in_array('all', $domains, true) || in_array('*', $domains, true)) {
            return true;
        }
        if ($domains === []) {
            return false;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return false;
        }
        $host = explode('@', $host)[0];
        foreach ($domains as $d) {
            if ($host === $d || str_ends_with($host, '.' . $d)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Transcribes an online video (YouTube, Twitch, Arte...) via yt-dlp + whisper.cpp.
     * Restricted to the domains authorized in the config.
     */
    public static function transcribeVideoUrl(
        string $url,
        Config $conf,
        float $ignoreStart = 0,
        float $ignoreEnd = 0,
    ): string {
        $url = trim($url);
        if ($url === '') {
            return Lang::t('transcription.url_missing');
        }
        if (!self::allowedVideoUrl($url, $conf)) {
            $domains = $conf->get('video_url', 'domaines_autorises', '');
            return Lang::t('transcription.site_not_allowed', [
                'domaines' => $domains !== '' ? $domains : Lang::t('transcription.no_domains'),
            ]);
        }

        $tmpDir = '/var/tmp/hermes_ytdlp_' . bin2hex(random_bytes(6));
        if (!is_dir($tmpDir) && !mkdir($tmpDir, 0775, true)) {
            return Lang::t('transcription.temp_dir_failed');
        }
        $outputPattern = $tmpDir . '/audio.%(ext)s';
        try {
            try {
                [$code, , $stderr] = self::execCommand([
                    'yt-dlp', '-f', 'bestaudio/best', '-o', $outputPattern, $url,
                ], 1800);
            } catch (TimeoutException) {
                return Lang::t('transcription.ytdlp_timeout');
            } catch (ProcessStartException) {
                return Lang::t('transcription.ytdlp_missing');
            } catch (\Throwable $e) {
                throw $e;
            }
            if ($code !== 0) {
                $err = mb_substr($stderr, -500, null, 'UTF-8');
                return Lang::t('transcription.ytdlp_failed', ['err' => $err]);
            }

            $files = array_values(array_filter(glob($tmpDir . '/audio.*') ?: [], 'is_file'));
            if ($files === []) {
                return Lang::t('transcription.ytdlp_no_file');
            }
            $cheminAudio = $files[0];
            $fileName = basename($cheminAudio);

            try {
                $outputFormat = $conf->get('whisper', 'audio_format', 'wav');
                [$donnees, $extSortie] = self::extractAudioFfmpeg(
                    null, $fileName, $ignoreStart, $ignoreEnd, $cheminAudio, $outputFormat,
                );
                $fileName = pathinfo($fileName, PATHINFO_FILENAME) . '.' . $extSortie;
            } catch (TimeoutException) {
                return Lang::t('transcription.ffmpeg_timeout');
            } catch (FfmpegException $e) {
                return Lang::t('transcription.ffmpeg_error', ['msg' => $e->getMessage()]);
            } catch (ProcessStartException) {
                return Lang::t('transcription.ffmpeg_missing');
            }

            // Audio already normalized/cut: retry without cutting.
            return self::transcribeAudio($donnees, $fileName, $conf);
        } finally {
            foreach (glob($tmpDir . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($tmpDir);
        }
    }

    // ------------------------------------------------------------------
    // Image generation (stablediffusion.cpp)
    // ------------------------------------------------------------------

    /**
     * Generates an image via stablediffusion.cpp (OpenAI API /v1/images/generations).
     * Returns a JSON string: {__image_generee__, b64, mime, nom, format}.
     */
    public static function generateImage(
        string $prompt,
        Config $conf,
        string $negativePrompt = '',
        string $size = '',
    ): string {
        try {
            $baseUrl = rtrim($conf->get('image', 'base_url', 'http://localhost:8082'), '/');
            $endpoint = $conf->get('image', 'endpoint', '/v1/images/generations');
            $size = $size !== '' ? $size : $conf->get('image', 'size', '512x512');
            $steps = trim($conf->get('image', 'steps', ''));

            $payload = [
                'prompt' => $prompt, 'size' => $size, 'n' => 1, 'response_format' => 'b64_json',
            ];
            if ($negativePrompt !== '') {
                $payload['negative_prompt'] = $negativePrompt;
            }
            if ($steps !== '') {
                $payload['steps'] = (int) $steps;
            }

            try {
                [$status, $decode, ] = Http::request('POST', $baseUrl . $endpoint, $payload, 600);
            } catch (\Throwable $e) {
                if ($e instanceof NetworkException) {
                    return Lang::t('tools.image_network_error');
                }
                throw $e;
            }
            if ($status >= 400) {
                return Lang::t('tools.image_http_error', ['status' => $status]);
            }
            $images = is_array($decode) ? ($decode['data'] ?? []) : [];
            if ($images === [] || !isset($images[0]['b64_json'])) {
                return Lang::t('tools.image_none_returned');
            }
            $b64 = (string) $images[0]['b64_json'];
            $nom = 'image_' . date('Ymd_His') . '.png';
            return json_encode([
                '__image_generee__' => true,
                'b64' => $b64, 'mime' => 'image/png', 'nom' => $nom, 'format' => 'png',
            ], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            return Lang::t('tools.image_error', ['msg' => $e->getMessage()]);
        }
    }

    // ------------------------------------------------------------------
    // Speech synthesis (TTS) — audio.cpp (OpenAI API /v1/audio/speech)
    // ------------------------------------------------------------------

    /**
     * Speech synthesis of a text. Not an LLM tool: called from the interface.
     *
     * When audio.split_tts is enabled, the text is split into sentences and
     * each piece is synthesized separately (audio.cpp crashes on long texts),
     * then the WAV pieces are concatenated into a single file.
     *
     * @return array{0:string, 1:string} [donnees_audio, mime]
     */
    public static function generateTts(string $text, Config $conf): array
    {
        $text = trim($text);
        if ($text === '') {
            throw new \RuntimeException(Lang::t('tts.empty_text'));
        }
        if ($conf->getbool('audio', 'split_tts', false)) {
            return self::generateTtsSplit($text, $conf);
        }
        return self::synthOne($text, $conf);
    }

    /**
     * One TTS request to audio.cpp (unchanged wire format: input/model/voice/
     * language). Long timeout: synthesis can be slow on a big chunk.
     *
     * @return array{0:string, 1:string} [corps, mime]
     */
    private static function synthOne(string $text, Config $conf): array
    {
        $baseUrl = rtrim($conf->get('audio', 'base_url', 'http://localhost:8083'), '/');
        $endpoint = $conf->get('audio', 'endpoint', '/v1/audio/speech');
        $model = trim($conf->get('audio', 'model', ''));
        $voice = trim($conf->get('audio', 'voice', ''));
        $language = trim($conf->get('audio', 'language', ''));

        $payload = ['input' => $text];
        if ($model !== '') {
            $payload['model'] = $model;
        }
        if ($voice !== '') {
            $payload['voice'] = $voice;
        }
        if ($language !== '') {
            $payload['language'] = $language;
        }

        $url = $baseUrl . $endpoint;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 900,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            throw new NetworkException(Lang::t('tts.network_error', ['err' => $err]));
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $mime = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        if ($status >= 400) {
            $msg = Lang::t('tts.http_error', ['status' => $status]);
            if (!empty($raw)) {
                $msg .= ' - ' . mb_substr(trim($raw), 0, 500, 'UTF-8');
            }
            throw new \RuntimeException($msg);
        }
        $mime = trim(explode(';', $mime)[0]) ?: 'audio/mpeg';
        return [(string) $raw, $mime];
    }

    /**
     * Split + synthesize piece by piece + concatenate. A failure on any piece
     * fails the whole generation (routeTts answers 502).
     *
     * @return array{0:string, 1:string}
     */
    private static function generateTtsSplit(string $text, Config $conf): array
    {
        $pieces = self::splitSentences($text);
        $wavs = [];
        $mime = 'audio/wav';
        foreach ($pieces as $piece) {
            [$body, $pieceMime] = self::synthOne($piece, $conf);
            $wavs[] = $body;
            $mime = $pieceMime;
        }
        if (count($wavs) === 1) {
            // Single piece: no concatenation needed.
            return [$wavs[0], $mime];
        }
        return [self::concatWav($wavs), $mime];
    }

    /**
     * Cut the text into sentences (break after . ! ? followed by whitespace,
     * optional closing quote kept with the sentence), then apply a safety
     * net: any piece longer than $maxChars is cut at punctuation, else at a
     * space, else hard-cut (piece without any punctuation at all).
     *
     * @return string[]
     */
    private static function splitSentences(string $text, int $maxChars = 500): array
    {
        // Coupe après . ! ? ; un guillemet fermant éventuel est capturé puis
        // réattaché au morceau précédent (il appartient à la phrase).
        // Pas de PREG_SPLIT_NO_EMPTY : il supprimerait les séparateurs vides
        // et casserait l'alternance morceau/séparateur.
        $parts = preg_split('~(?<=[.!?])(["\'»”’]*)\s+~u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false || $parts === []) {
            $parts = [$text];
        }
        $raw = [];
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                // Séparateur capturé (guillemet) : on le recolle au morceau précédent.
                if ($raw !== []) {
                    $raw[count($raw) - 1] .= $part;
                }
                continue;
            }
            $raw[] = $part;
        }
        $out = [];
        foreach ($raw as $part) {
            $part = trim($part);
            while (mb_strlen($part) > $maxChars) {
                $head = mb_substr($part, 0, $maxChars);
                $cut = false;
                foreach (['. ', '! ', '? '] as $p) {
                    $pos = mb_strrpos($head, $p);
                    if ($pos !== false && $pos > 0) {
                        $cut = $pos + 1; // keep the punctuation with the piece
                        break;
                    }
                }
                if ($cut === false) {
                    $pos = mb_strrpos($head, ' ');
                    $cut = ($pos !== false && $pos > 0) ? $pos : $maxChars;
                }
                $out[] = rtrim(mb_substr($part, 0, $cut));
                $part = ltrim(mb_substr($part, $cut));
            }
            if ($part !== '') {
                $out[] = $part;
            }
        }
        return $out;
    }

    /**
     * Concatenate PCM WAV bodies into a single WAV: verify homogeneous format
     * (sample rate, channels, bit depth), glue the PCM data, rewrite a 44-byte
     * RIFF/WAVE header. Throws if a body is not a readable WAV or formats differ.
     *
     * @param string[] $wavs Complete WAV bodies (header included).
     */
    private static function concatWav(array $wavs): string
    {
        $fmt = null;
        $pcm = '';
        foreach ($wavs as $wav) {
            $info = self::wavPcm($wav);
            if ($info === null) {
                throw new \RuntimeException(Lang::t('tts.error', ['msg' => 'impossible de concaténer : réponse non-WAV']));
            }
            $key = $info['sampleRate'] . '|' . $info['channels'] . '|' . $info['bits'];
            if ($fmt === null) {
                $fmt = $key;
            } elseif ($fmt !== $key) {
                throw new \RuntimeException(Lang::t('tts.error', ['msg' => 'impossible de concaténer : formats hétérogènes']));
            }
            $pcm .= $info['data'];
        }
        if ($fmt === null) {
            throw new \RuntimeException(Lang::t('tts.error', ['msg' => 'impossible de concaténer : aucun morceau WAV']));
        }
        [$sampleRate, $channels, $bits] = array_map('intval', explode('|', $fmt));
        $byteRate = (int) ($sampleRate * $channels * $bits / 8);
        $blockAlign = (int) ($channels * $bits / 8);
        $dataLen = strlen($pcm);
        $riffLen = 36 + $dataLen; // 44 bytes of header in total
        $hdr = 'RIFF' . pack('V', $riffLen) . 'WAVE'
            . 'fmt ' . pack('V', 16) . pack('v', 1) . pack('v', $channels)
            . pack('V', $sampleRate) . pack('V', $byteRate)
            . pack('v', $blockAlign) . pack('v', $bits)
            . 'data' . pack('V', $dataLen);
        return $hdr . $pcm;
    }

    /**
     * Extract the PCM data of a WAV (first 'data' chunk), reading sample rate /
     * channels / bits from the 'fmt ' chunk. Null if not a readable RIFF/WAVE.
     *
     * @return array{sampleRate:int, channels:int, bits:int, data:string}|null
     */
    private static function wavPcm(string $wav): ?array
    {
        if (strlen($wav) < 12 || substr($wav, 0, 4) !== 'RIFF' || substr($wav, 8, 4) !== 'WAVE') {
            return null;
        }
        $pos = 12;
        $len = strlen($wav);
        $sampleRate = 0;
        $channels = 0;
        $bits = 0;
        $data = null;
        while ($pos + 8 <= $len) {
            $id = substr($wav, $pos, 4);
            $size = unpack('V', substr($wav, $pos + 4, 4))[1];
            $body = $pos + 8;
            if ($id === 'fmt ' && $size >= 16 && $body + 16 <= $len) {
                $channels = unpack('v', substr($wav, $body + 2, 2))[1];
                $sampleRate = unpack('V', substr($wav, $body + 4, 4))[1];
                $bits = unpack('v', substr($wav, $body + 14, 2))[1];
            } elseif ($id === 'data') {
                $data = substr($wav, $body, $size);
                break;
            }
            $pos = $body + $size + ($size & 1); // chunks are word-aligned
        }
        if ($data === null || $sampleRate <= 0 || $channels <= 0 || $bits <= 0) {
            return null;
        }
        return ['sampleRate' => $sampleRate, 'channels' => $channels, 'bits' => $bits, 'data' => $data];
    }
    // ------------------------------------------------------------------
    // File generation (txt, md, csv, pdf, docx, odt, xlsx, ods, pptx, odp, svg)
    // ------------------------------------------------------------------

    /**
     * Generates a downloadable file. Returns a JSON string:
     * {__fichier_genere__, b64, mime, nom, format, telechargement_url}.
     * The file is saved on disk in data/generated_files/
     * with a unique identifier to avoid duplicates.
     * A {id}.meta metadata file stores user_id and conversation_id
     * to check download rights.
     */
    public static function generateFile(
        string $content,
        string $format,
        string $fileName,
        int $userId = 0,
        string $convId = '',
    ): string {
        $fmt = strtolower(ltrim($format, '.'));
        if (!str_contains($fileName, '.')) {
            $fileName .= '.' . $fmt;
        }
        try {
            if (in_array($fmt, ['txt', 'md', 'csv'], true)) {
                $data = $content;
                $mime = match ($fmt) {
                    'txt' => 'text/plain',
                    'md' => 'text/markdown',
                    default => 'text/csv',
                };
            } elseif ($fmt === 'pdf') {
                $data = DocumentGenerator::generate($content, 'pdf');
                $mime = 'application/pdf';
            } elseif ($fmt === 'docx') {
                $data = DocumentGenerator::generate($content, 'docx');
                $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
            } elseif ($fmt === 'odt') {
                $data = DocumentGenerator::generate($content, 'odt');
                $mime = 'application/vnd.oasis.opendocument.text';
            } elseif ($fmt === 'xlsx') {
                $data = DocumentGenerator::generate($content, 'xlsx');
                $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
            } elseif ($fmt === 'ods') {
                $data = DocumentGenerator::generate($content, 'ods');
                $mime = 'application/vnd.oasis.opendocument.spreadsheet';
            } elseif ($fmt === 'pptx') {
                $data = DocumentGenerator::generate($content, 'pptx');
                $mime = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';
            } elseif ($fmt === 'odp') {
                $data = DocumentGenerator::generate($content, 'odp');
                $mime = 'application/vnd.oasis.opendocument.presentation';
            } elseif ($fmt === 'svg') {
                $data = DocumentGenerator::generate($content, 'svg');
                $mime = 'image/svg+xml';
            } else {
                return Lang::t('tools.format_unsupported', ['format' => $format]);
            }
            $b64 = base64_encode($data);

            // Save on disk with a unique ID to avoid duplicates
            $telechargementUrl = '';
            $repertoireGen = __DIR__ . '/../data/generated_files';
            if (!is_dir($repertoireGen)) {
                @mkdir($repertoireGen, 0775, true);
            }
            if (is_dir($repertoireGen)) {
                $idUnique = bin2hex(random_bytes(8));
                if ($idUnique === '') {
                    return Lang::t('tools.file_id_error');
                }
                $nomBase = basename($fileName);
                $cheminFichier = $repertoireGen . '/' . $idUnique . '_' . $nomBase;
                if (file_put_contents($cheminFichier, $data) !== false) {
                    // Store the access-control metadata
                    $meta = json_encode([
                        'user_id' => $userId,
                        'conversation_id' => $convId,
                        'nom_original' => $nomBase,
                        'mime' => $mime,
                        'format' => $fmt,
                    ], JSON_UNESCAPED_UNICODE);
                    if (file_put_contents($cheminFichier . '.meta', $meta) === false) {
                        return Lang::t('tools.file_metadata_error');
                    }
                    $telechargementUrl = '/api/fichiers/' . rawurlencode($idUnique) . '/' . rawurlencode($nomBase);
                } else {
                    return Lang::t('tools.file_write_error', ['chemin' => $cheminFichier]);
                }
            }

            return json_encode([
                '__fichier_genere__' => true,
                'b64' => $b64, 'mime' => $mime, 'nom' => $fileName, 'format' => $fmt,
                'telechargement_url' => $telechargementUrl,
            ], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            return Lang::t('tools.file_generation_error', ['fmt' => $fmt, 'msg' => $e->getMessage()]);
        }
    }

    // ------------------------------------------------------------------
    // Catalog (JSON schema for the LLM)
    // ------------------------------------------------------------------

    /** Tools catalog in OpenAI "tools" format. */
    public static function catalogue(): array
    {
        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'toolWeather',
                    'description' => Lang::t('cat.toolWeather.desc'),
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'city' => ['type' => 'string', 'description' => Lang::t('cat.toolWeather.param.city')],
                        ],
                        'required' => ['city'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'toolWiki',
                    'description' => Lang::t('cat.toolWiki.desc'),
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'topic' => ['type' => 'string', 'description' => Lang::t('cat.toolWiki.param.topic')],
                        ],
                        'required' => ['topic'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'toolCurrency',
                    'description' => Lang::t('cat.toolCurrency.desc'),
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'amount' => ['type' => 'number', 'description' => Lang::t('cat.toolCurrency.param.amount')],
                            'fromCurrency' => ['type' => 'string', 'description' => Lang::t('cat.toolCurrency.param.fromCurrency')],
                            'toCurrency' => ['type' => 'string', 'description' => Lang::t('cat.toolCurrency.param.toCurrency')],
                        ],
                        'required' => ['amount', 'fromCurrency', 'toCurrency'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'toolDuckDuckGo',
                    'description' => Lang::t('cat.toolDuckDuckGo.desc'),
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => ['type' => 'string', 'description' => Lang::t('cat.toolDuckDuckGo.param.query')],
                            'numResults' => ['type' => 'integer', 'description' => Lang::t('cat.toolDuckDuckGo.param.numResults'), 'default' => 5],
                        ],
                        'required' => ['query'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'toolFetchPage',
                    'description' => Lang::t('cat.toolFetchPage.desc'),
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'url' => ['type' => 'string', 'description' => Lang::t('cat.toolFetchPage.param.url')],
                            'maxChars' => ['type' => 'integer', 'description' => Lang::t('cat.toolFetchPage.param.maxChars'), 'default' => 1024000],
                        ],
                        'required' => ['url'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'toolDateTime',
                    'description' => Lang::t('cat.toolDateTime.desc'),
                    'parameters' => ['type' => 'object'],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'generateFile',
                    'description' => Lang::t('cat.generateFile.desc'),
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'content' => ['type' => 'string', 'description' => Lang::t('cat.generateFile.param.content')],
                            'format' => ['type' => 'string', 'enum' => ['txt', 'md', 'csv', 'pdf', 'docx', 'odt', 'xlsx', 'ods', 'pptx', 'odp', 'svg'], 'description' => Lang::t('cat.generateFile.param.format')],
                            'fileName' => ['type' => 'string', 'description' => Lang::t('cat.generateFile.param.fileName')],
                        ],
                        'required' => ['content', 'format', 'fileName'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'generateImage',
                    'description' => Lang::t('cat.generateImage.desc'),
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'prompt' => ['type' => 'string', 'description' => Lang::t('cat.generateImage.param.prompt')],
                            'negativePrompt' => ['type' => 'string', 'description' => Lang::t('cat.generateImage.param.negativePrompt')],
                            'size' => ['type' => 'string', 'description' => Lang::t('cat.generateImage.param.size')],
                        ],
                        'required' => ['prompt'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'transcribeAudio',
                    'description' => Lang::t('cat.transcribeAudio.desc'),
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'ignoreStartSeconds' => ['type' => 'number', 'description' => Lang::t('cat.transcribeAudio.param.ignoreStartSeconds')],
                            'ignoreEndSeconds' => ['type' => 'number', 'description' => Lang::t('cat.transcribeAudio.param.ignoreEndSeconds')],
                        ],
                        'required' => [],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'transcribeVideoUrl',
                    'description' => Lang::t('cat.transcribeVideoUrl.desc'),
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'url' => ['type' => 'string', 'description' => Lang::t('cat.transcribeVideoUrl.param.url')],
                            'ignoreStartSeconds' => ['type' => 'number', 'description' => Lang::t('cat.transcribeVideoUrl.param.ignoreStartSeconds')],
                            'ignoreEndSeconds' => ['type' => 'number', 'description' => Lang::t('cat.transcribeVideoUrl.param.ignoreEndSeconds')],
                        ],
                        'required' => ['url'],
                    ],
                ],
            ],
        ];
    }

    /** Display icons of the tools (used in the web interface). */
    public static function icons(): array
    {
        return [
            'toolWeather' => Lang::t('icon.toolWeather'),
            'toolWiki' => Lang::t('icon.toolWiki'),
            'toolCurrency' => Lang::t('icon.toolCurrency'),
            'toolDuckDuckGo' => Lang::t('icon.toolDuckDuckGo'),
            'toolFetchPage' => Lang::t('icon.toolFetchPage'),
            'toolDateTime' => Lang::t('icon.toolDateTime'),
            'generateFile' => Lang::t('icon.generateFile'),
            'transcribeAudio' => Lang::t('icon.transcribeAudio'),
            'transcribeVideoUrl' => Lang::t('icon.transcribeVideoUrl'),
            'generateImage' => Lang::t('icon.generateImage'),
            'ssh_exec' => Lang::t('icon.ssh_exec'),
            'ssh_read_file' => Lang::t('icon.ssh_read_file'),
            'ssh_write_file' => Lang::t('icon.ssh_write_file'),
        ];
    }

    /** List of tools enabled according to the [tools] section of the config. */
    public static function activeTools(Config $conf, string $mode = SshTools::MODE_READ): array
    {
        $mapping = [
            'enable_meteo' => 'toolWeather',
            'enable_wiki' => 'toolWiki',
            'enable_argent' => 'toolCurrency',
            'enable_duckduckgo' => 'toolDuckDuckGo',
            'enable_recup_page' => 'toolFetchPage',
            'enable_datetime' => 'toolDateTime',
            'enable_generer_fichier' => 'generateFile',
            'enable_transcrire_audio' => 'transcribeAudio',
            'enable_transcrire_video_url' => 'transcribeVideoUrl',
            'enable_generation_image' => 'generateImage',
        ];
        $catalogue = self::catalogue();
        $active = [];
        foreach ($mapping as $key => $nom) {
            if ($conf->getbool('tools', $key, true)) {
                foreach ($catalogue as $o) {
                    if (($o['function']['name'] ?? '') === $nom) {
                        $active[] = $o;
                    }
                }
            }
        }
        // SSH tools (opt-in: tools.enable_ssh; filtered by mode —
        // ssh_write_file is removed in read-only mode).
        if ($conf->getbool('tools', 'enable_ssh', false)) {
            foreach (SshTools::schemas($conf, $mode) as $schema) {
                $active[] = $schema;
            }
        }
        return $active;
    }

    /**
     * Central dispatcher: calls the right function according to the name returned by the LLM.
     *
     * @param array<string,mixed> $args tool arguments
     * @param array{nom?:string, donnees?:string}|null $attachedFile attached audio/video file (web)
     * @param string $mode conversation mode for SSH tools ('read' or 'write')
     * @param array{notifier?: callable, tick?: callable} $sshCtx SSH context: SSE
     *        notifier and progress tick (passphrase wait during a chat turn)
     */
    public static function executeTool(
        string $nom,
        array $args,
        ?Config $conf = null,
        ?array $attachedFile = null,
        int $userId = 0,
        string $convId = '',
        string $mode = SshTools::MODE_READ,
        array $sshCtx = [],
    ): string {
        switch ($nom) {
            case 'toolWeather':
                return self::toolWeather((string) ($args['city'] ?? ''));
            case 'toolWiki':
                return self::toolWiki((string) ($args['topic'] ?? ''));
            case 'toolCurrency':
                return self::toolCurrency(
                    (float) ($args['amount'] ?? 0),
                    (string) ($args['fromCurrency'] ?? ''),
                    (string) ($args['toCurrency'] ?? ''),
                );
            case 'toolDuckDuckGo':
                return self::toolDuckDuckGo((string) ($args['query'] ?? ''), (int) ($args['numResults'] ?? 10));
            case 'toolFetchPage':
                return self::toolFetchPage((string) ($args['url'] ?? ''), (int) ($args['maxChars'] ?? 1024000));
            case 'toolDateTime':
                return self::toolDateTime();
            case 'generateFile':
                return self::generateFile(
                    (string) ($args['content'] ?? ''),
                    (string) ($args['format'] ?? ''),
                    (string) ($args['fileName'] ?? ''),
                    $userId,
                    $convId,
                );
            case 'generateImage':
                if ($conf === null) {
                    $conf = new Config();
                }
                return self::generateImage(
                    (string) ($args['prompt'] ?? ''),
                    $conf,
                    (string) ($args['negativePrompt'] ?? ''),
                    (string) ($args['size'] ?? ''),
                );
            case 'transcribeAudio':
                if ($attachedFile !== null && isset($attachedFile['donnees'], $attachedFile['nom'])) {
                    if ($conf === null) {
                        $conf = new Config();
                    }
                    return self::transcribeAudio(
                        (string) $attachedFile['donnees'],
                        (string) $attachedFile['nom'],
                        $conf,
                        (float) ($args['ignoreStartSeconds'] ?? 0),
                        (float) ($args['ignoreEndSeconds'] ?? 0),
                    );
                }
                return Lang::t('tools.audio_file_missing');
            case 'transcribeVideoUrl':
                if ($conf === null) {
                    $conf = new Config();
                }
                return self::transcribeVideoUrl(
                    (string) ($args['url'] ?? ''),
                    $conf,
                    (float) ($args['ignoreStartSeconds'] ?? 0) ?: 0,
                    (float) ($args['ignoreEndSeconds'] ?? 0) ?: 0,
                );
            case 'ssh_exec':
            case 'ssh_read_file':
            case 'ssh_write_file':
                if ($conf === null) {
                    $conf = new Config();
                }
                return SshTools::execute($conf, $nom, $args, $mode, $userId, $sshCtx);
        }
        return Lang::t('tools.unknown_tool', ['nom' => $nom]);
    }
}
