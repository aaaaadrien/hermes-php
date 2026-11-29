<?php
/**
 * ffmpeg failure
 * =====================================================
 * Raised when an ffmpeg invocation exits with a non-zero status.
 * Caught by type only — never compare its message.
 */

declare(strict_types=1);

namespace Hermes;

class FfmpegException extends \RuntimeException
{
}
