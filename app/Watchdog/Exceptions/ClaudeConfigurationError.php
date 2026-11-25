<?php

namespace App\Watchdog\Exceptions;

use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * The Claude API can't be used at all (bad key, unknown model, rejected request).
 *
 * Every signal would fail the same way, so this stops the scan with a clear message
 * instead of quietly marking every signal "needs human review".
 */
class ClaudeConfigurationError extends RuntimeException
{
    public static function missingKey(): self
    {
        return new self('ANTHROPIC_API_KEY is not set. Add it to your .env file.');
    }

    public static function fromResponse(Response $response, string $model): self
    {
        $type = $response->json('error.type', 'unknown_error');
        $message = $response->json('error.message', 'no details');

        $hint = match ($response->status()) {
            401 => 'Check ANTHROPIC_API_KEY in your .env file.',
            403 => 'This API key is not allowed to make this request.',
            404 => "Check ANTHROPIC_MODEL: \"{$model}\" was not found or is not available to your account.",
            default => "Check that ANTHROPIC_MODEL (\"{$model}\") supports structured outputs.",
        };

        return new self("Claude API rejected the request ({$response->status()} {$type}: {$message}). {$hint}");
    }
}
