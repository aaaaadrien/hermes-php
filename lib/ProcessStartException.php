<?php
/**
 * External process failed to start
 * =====================================================
 * Raised when a required binary (ffmpeg, yt-dlp, whisper.cpp...) is
 * missing or cannot be launched. Caught by type only — never compare
 * its message.
 */

declare(strict_types=1);

namespace Hermes;

class ProcessStartException extends \RuntimeException
{
}
