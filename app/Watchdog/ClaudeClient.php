<?php

namespace App\Watchdog;

use App\Watchdog\Data\ClaudeResponse;
use App\Watchdog\Exceptions\ClaudeConfigurationError;
use App\Watchdog\Exceptions\ClaudeRequestFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

/**
 * Thin wrapper around POST /v1/messages using Laravel's Http client.
 *
 * Its main job is sorting failures into two kinds:
 *  - ClaudeConfigurationError: retrying can't help (bad key, unknown model) -> stop the scan.
 *  - ClaudeRequestFailed: might work next time (timeout, 429, 5xx) -> handled per signal.
 */
class ClaudeClient
{
    /** Statuses that mean our setup is wrong, not that this one request was unlucky. */
    private const CONFIGURATION_ERROR_STATUSES = [400, 401, 403, 404];

    /**
     * @param  array<string, mixed>  $payload  Request body without "model" (added here from config).
     */
    public function createMessage(array $payload): ClaudeResponse
    {
        $key = Config::get('services.anthropic.key');

        if (blank($key)) {
            throw ClaudeConfigurationError::missingKey();
        }

        $startedAt = hrtime(true);

        try {
            $response = Http::baseUrl(Config::string('services.anthropic.base_url'))
                ->withHeaders([
                    'x-api-key' => $key,
                    'anthropic-version' => Config::string('services.anthropic.version'),
                ])
                ->acceptJson()
                ->timeout(Config::integer('services.anthropic.timeout_seconds'))
                ->post('/v1/messages', ['model' => $this->model(), ...$payload]);
        } catch (ConnectionException $e) {
            throw new ClaudeRequestFailed('Could not reach the Claude API: '.$e->getMessage(), previous: $e);
        }

        if (in_array($response->status(), self::CONFIGURATION_ERROR_STATUSES, true)) {
            throw ClaudeConfigurationError::fromResponse($response, $this->model());
        }

        if ($response->failed()) {
            throw ClaudeRequestFailed::fromResponse($response);
        }

        $latencyMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);

        return new ClaudeResponse($response->json(), $latencyMs);
    }

    public function model(): string
    {
        return Config::string('services.anthropic.model');
    }
}
