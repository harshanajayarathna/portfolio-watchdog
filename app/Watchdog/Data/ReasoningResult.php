<?php

namespace App\Watchdog\Data;

final readonly class ReasoningResult
{
    /**
     * @param  list<string>  $errors  One entry per failed attempt.
     * @param  int  $inputTokens  Across all attempts, including failed ones.
     * @param  int  $outputTokens  Across all attempts, including failed ones.
     */
    private function __construct(
        public ?ActionProposal $proposal,
        public array $errors,
        public int $inputTokens,
        public int $outputTokens,
    ) {}

    public static function success(ActionProposal $proposal, TokenUsage $usage): self
    {
        return new self($proposal, [], $usage->input, $usage->output);
    }

    /**
     * @param  list<string>  $errors
     */
    public static function failure(array $errors, TokenUsage $usage): self
    {
        return new self(null, $errors, $usage->input, $usage->output);
    }

    public function succeeded(): bool
    {
        return $this->proposal !== null;
    }
}
