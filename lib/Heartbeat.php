<?php
/**
 * SSE keepalive
 * ===========================
 * Sends a `keepalive` event every $interval seconds while a long
 * operation (yt-dlp, ffmpeg, whisper, LLM) runs and the SSE stream
 * is silent, so intermediate proxies (Cloudflare, firewalls, NAT)
 * do not cut the connection for inactivity.
 *
 * One process = one request (mod_php prefork, php-fpm, built-in
 * server), so the static state is per-request. tick() is a no-op
 * when start() was never called or the headers were not sent yet.
 */

declare(strict_types=1);

namespace Hermes;

class Heartbeat
{
    /** Default seconds between two pings. */
    private const DEFAULT_INTERVAL = 15;

    private static ?int $lastPing = null;
    private static int $interval = self::DEFAULT_INTERVAL;

    /** Activates the heartbeat (to be called after sseHeaders()). */
    public static function start(int $interval = self::DEFAULT_INTERVAL): void
    {
        self::$interval = max(1, $interval);
        self::$lastPing = time();
    }

    /** Deactivates the heartbeat (end of the request). */
    public static function stop(): void
    {
        self::$lastPing = null;
    }

    /**
     * Called from long-running loops (proc_open poll, cURL progress
     * callbacks, multi-handle pump). Emits a ping when the interval
     * has elapsed; otherwise a cheap no-op.
     */
    public static function tick(): void
    {
        if (self::$lastPing === null || !headers_sent()) {
            return;
        }
        $now = time();
        if ($now - self::$lastPing < self::$interval) {
            return;
        }
        self::$lastPing = $now;
        echo "event: keepalive\ndata: {}\n\n";
        @flush();
    }
}
