<?php

namespace App\Watchdog\Exceptions;

use RuntimeException;

/**
 * Someone already approved or dismissed this action (e.g. a double click, or two tabs).
 */
class ActionAlreadyDecided extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This action has already been decided.');
    }
}
