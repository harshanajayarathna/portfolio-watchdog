<?php

namespace App\Watchdog\Data;

use Illuminate\Support\Facades\Config;

/**
 * Running total of tokens across the attempts for one issue (retries cost money too).
 */
final class TokenUsage
{
    public int $input = 0;

    public int $output = 0;

    public function add(ClaudeResponse $response): void
    {
        $this->input += $response->inputTokens();
        $this->output += $response->outputTokens();
    }

    /**
     * Cost in USD at the configured per-million-token prices (thinking tokens are billed,
     * and counted, as output).
     */
    public static function costEstimate(int $inputTokens, int $outputTokens): float
    {
        return ($inputTokens * Config::float('services.anthropic.price_input_per_mtok')
            + $outputTokens * Config::float('services.anthropic.price_output_per_mtok')) / 1_000_000;
    }
}
