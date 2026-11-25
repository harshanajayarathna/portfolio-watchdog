<?php

namespace App\Watchdog\Evals;

final readonly class CheckResult
{
    public function __construct(
        public string $name,
        public bool $passed,
        // What was expected and what actually happened, in plain words.
        public string $detail,
    ) {}

    /**
     * @return array{name: string, passed: bool, detail: string}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'passed' => $this->passed, 'detail' => $this->detail];
    }
}
