<?php

namespace App\Watchdog\Exceptions;

use RuntimeException;

/**
 * The message still contains something like "[date/time]" that a human must fill in.
 */
class MessageHasPlaceholders extends RuntimeException
{
    /**
     * @param  list<string>  $placeholders
     */
    public function __construct(public readonly array $placeholders)
    {
        parent::__construct('Replace '.implode(', ', $placeholders).' before sending.');
    }
}
