<?php
/**
 * Network failure
 * =====================================================
 * Raised when an HTTP request cannot be completed (connection error,
 * DNS failure, bad status...). Caught by type only — never compare
 * its message.
 */

declare(strict_types=1);

namespace Hermes;

class NetworkException extends \RuntimeException
{
}
