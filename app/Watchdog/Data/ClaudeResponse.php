<?php

namespace App\Watchdog\Data;

/**
 * The parts of a Messages API response we care about.
 */
final readonly class ClaudeResponse
{
    /**
     * @param  array<string, mixed>  $body  Decoded JSON response.
     */
    public function __construct(
        public array $body,
        public int $latencyMs,
    ) {}

    /**
     * The first text block. With adaptive thinking the response may also contain
     * "thinking" blocks, so we can't just take content[0].
     */
    public function text(): ?string
    {
        foreach ($this->body['content'] ?? [] as $block) {
            if (($block['type'] ?? null) === 'text') {
                return $block['text'];
            }
        }

        return null;
    }

    public function stopReason(): ?string
    {
        return $this->body['stop_reason'] ?? null;
    }

    public function model(): ?string
    {
        return $this->body['model'] ?? null;
    }

    public function inputTokens(): int
    {
        return (int) ($this->body['usage']['input_tokens'] ?? 0);
    }

    public function outputTokens(): int
    {
        return (int) ($this->body['usage']['output_tokens'] ?? 0);
    }
}
