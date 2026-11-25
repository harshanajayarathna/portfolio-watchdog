<?php

namespace App\Watchdog\Evals;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * The set of scenarios to run, plus the "today" they all assume.
 */
final readonly class EvalScenarios
{
    /**
     * @param  list<EvalScenario>  $scenarios
     */
    public function __construct(
        public CarbonImmutable $today,
        public array $scenarios,
    ) {}

    public static function load(?string $path = null): self
    {
        /** @var array{today: string, scenarios: list<array<string, mixed>>} $file */
        $file = require $path ?? resource_path('evals/scenarios.php');

        $scenarios = array_map(fn (array $data) => EvalScenario::fromArray($data), $file['scenarios']);

        $names = array_map(fn (EvalScenario $scenario) => $scenario->name, $scenarios);
        if (count($names) !== count(array_unique($names))) {
            throw new InvalidArgumentException('Scenario names must be unique.');
        }

        return new self(CarbonImmutable::parse($file['today']), $scenarios);
    }

    /**
     * Just one scenario (for `--only=name` while tuning).
     */
    public function only(string $name): self
    {
        $matches = array_values(array_filter($this->scenarios, fn (EvalScenario $scenario) => $scenario->name === $name));

        if ($matches === []) {
            throw new InvalidArgumentException("No scenario named \"{$name}\".");
        }

        return new self($this->today, $matches);
    }
}
