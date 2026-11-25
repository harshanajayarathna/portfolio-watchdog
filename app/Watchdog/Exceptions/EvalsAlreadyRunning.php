<?php

namespace App\Watchdog\Exceptions;

use RuntimeException;

class EvalsAlreadyRunning extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('An eval run is already in progress. Try again when it has finished.');
    }
}
