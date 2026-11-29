<?php
/**
 * Operation timeout
 * =====================================================
 * Raised when an external process (ffmpeg, yt-dlp, whisper...) or a
 * network operation exceeds its allotted time. Caught by type only —
 * never compare its message.
 */

declare(strict_types=1);

namespace Hermes;

class TimeoutException extends \RuntimeException
{
}
