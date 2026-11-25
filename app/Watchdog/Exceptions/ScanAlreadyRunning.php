<?php

namespace App\Watchdog\Exceptions;

use RuntimeException;

/**
 * Another scan holds the lock (e.g. the 7am schedule and "Run scan now" at the same time).
 */
class ScanAlreadyRunning extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('A scan is already running. Try again when it has finished.');
    }
}
