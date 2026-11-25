<?php

namespace App\Watchdog\Data;

final readonly class ReasoningResult
{
    /**
     * @param  list<string>  $errors  One entry per failed attempt.
     */
    private function __construct(
        public ?ActionProposal $proposal,
        public array $errors,
    ) {}

    public static function success(ActionProposal $proposal): self
    {
        return new self($proposal, []);
    }

    /**
     * @param  list<string>  $errors
     */
    public static function failure(array $errors): self
    {
        return new self(null, $errors);
    }

    public function succeeded(): bool
    {
        return $this->proposal !== null;
    }
}
