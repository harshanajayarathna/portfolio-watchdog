<?php

namespace App\Watchdog\Exceptions;

use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * A single request failed in a way that may work next time (timeout, rate limit, overloaded, 5xx).
 * Handled per signal: retry once, then mark the signal "needs human review".
 */
class ClaudeRequestFailed extends RuntimeException
{
    public static function fromResponse(Response $response): self
    {
        $type = $response->json('error.type', 'unknown_error');

        return new self("Claude API returned {$response->status()} ({$type}).");
    }
}
