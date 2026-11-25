<?php

namespace App\Watchdog\Evals;

use App\Models\EvalRun;
use App\Models\User;
use App\Watchdog\ActivityLogger;
use App\Watchdog\ClaudeReasoner;
use App\Watchdog\Data\DraftAction;
use App\Watchdog\Data\TokenUsage;
use App\Watchdog\Exceptions\ClaudeConfigurationError;
use App\Watchdog\Exceptions\EvalsAlreadyRunning;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;

/**
 * Runs the scenarios through the real ClaudeReasoner and stores the results as an EvalRun.
 */
class EvalRunner
{
    private const LOCK_NAME = 'watchdog:eval';

    private const LOCK_SECONDS = 1800;

    public function __construct(
        private ClaudeReasoner $reasoner,
        private EvalChecks $checks,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  int  $repeat  Run each scenario this many times, to measure consistency.
     * @param  (Closure(array<string, mixed>): void)|null  $afterEachScenario  Receives each scenario's result, for live output.
     *
     * @throws ClaudeConfigurationError Stops the run; nothing is stored.
     * @throws EvalsAlreadyRunning
     */
    public function run(
        EvalScenarios $suite,
        int $repeat = 1,
        ?User $user = null,
        ?string $only = null,
        ?Closure $afterEachScenario = null,
    ): EvalRun {
        $lock = Cache::lock(self::LOCK_NAME, self::LOCK_SECONDS);

        if (! $lock->get()) {
            throw new EvalsAlreadyRunning;
        }

        try {
            return $this->runWithLock($suite, max(1, $repeat), $user, $only, $afterEachScenario);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  (Closure(array<string, mixed>): void)|null  $afterEachScenario
     */
    private function runWithLock(EvalScenarios $suite, int $repeat, ?User $user, ?string $only, ?Closure $afterEachScenario): EvalRun
    {
        // Eval calls are stored in the eval run, not one by one in the activity log.
        $reasoner = $this->reasoner->withoutActivityLog();
        $startedAt = hrtime(true);
        $results = [];

        foreach ($suite->scenarios as $scenario) {
            $runs = [];

            for ($i = 0; $i < $repeat; $i++) {
                $runs[] = $this->runOnce($reasoner, $scenario, $suite);
            }

            $results[] = $result = $this->scenarioResult($scenario, $runs);

            if ($afterEachScenario !== null) {
                $afterEachScenario($result);
            }
        }

        $inputTokens = array_sum(array_map(fn (array $result) => $result['input_tokens'], $results));
        $outputTokens = array_sum(array_map(fn (array $result) => $result['output_tokens'], $results));
        $passed = count(array_filter($results, fn (array $result) => $result['passed']));

        $evalRun = EvalRun::create([
            'model' => Config::string('services.anthropic.model'),
            'prompt_version' => $reasoner->promptVersion(),
            'repeat' => $repeat,
            'only' => $only,
            'scenarios_total' => count($results),
            'scenarios_passed' => $passed,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'cost_estimate' => TokenUsage::costEstimate($inputTokens, $outputTokens),
            'duration_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
            'results' => $results,
            'user_id' => $user?->id,
        ]);

        $this->logger->log(
            event: 'eval_run',
            description: "Evals: {$passed}/{$evalRun->scenarios_total} scenarios passed (prompt {$evalRun->prompt_version}).",
            context: [
                'eval_run_id' => $evalRun->id,
                'model' => $evalRun->model,
                'prompt_version' => $evalRun->prompt_version,
                'repeat' => $repeat,
                'only' => $only,
                'input_tokens' => $inputTokens,
                'output_tokens' => $outputTokens,
            ],
            userId: $user?->id,
        );

        return $evalRun;
    }

    /**
     * @return array<string, mixed>
     */
    private function runOnce(ClaudeReasoner $reasoner, EvalScenario $scenario, EvalScenarios $suite): array
    {
        $startedAt = hrtime(true);
        $result = $reasoner->reason($scenario->toReasoningInput($suite->today));
        $durationMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);

        $checks = $result->proposal === null
            // Two failed attempts in a row: the scenario can't pass.
            ? [new CheckResult('valid_output', false, implode(' ', $result->errors))]
            : $this->checks->run($scenario, $result->proposal);

        return [
            'passed' => array_all($checks, fn (CheckResult $check) => $check->passed),
            'checks' => array_map(fn (CheckResult $check) => $check->toArray(), $checks),
            'output' => $result->proposal?->toArray(),
            'priority' => $result->proposal?->priority->value,
            'action_set' => $result->proposal === null
                ? null
                : EvalChecks::actionSetKey(array_map(fn (DraftAction $action) => $action->actionType, $result->proposal->actions)),
            'input_tokens' => $result->inputTokens,
            'output_tokens' => $result->outputTokens,
            'duration_ms' => $durationMs,
        ];
    }

    /**
     * A scenario passes only if every repeat passed.
     *
     * @param  list<array<string, mixed>>  $runs
     * @return array<string, mixed>
     */
    private function scenarioResult(EvalScenario $scenario, array $runs): array
    {
        return [
            'name' => $scenario->name,
            'category' => $scenario->category,
            'description' => $scenario->description,
            'review_note' => $scenario->reviewNote,
            'expected' => $scenario->expectations(),
            'passed' => array_all($runs, fn (array $run) => $run['passed']),
            'input_tokens' => array_sum(array_column($runs, 'input_tokens')),
            'output_tokens' => array_sum(array_column($runs, 'output_tokens')),
            'consistency' => [
                'runs' => count($runs),
                'passed_runs' => count(array_filter($runs, fn (array $run) => $run['passed'])),
                'priority_stable' => $this->mostCommonCount(array_column($runs, 'priority')),
                'actions_stable' => $this->mostCommonCount(array_column($runs, 'action_set')),
            ],
            'runs' => $runs,
        ];
    }

    /**
     * How many runs gave the most common answer, e.g. 3 of 3 = fully consistent.
     *
     * @param  list<string|null>  $values
     */
    private function mostCommonCount(array $values): int
    {
        $counts = array_count_values(array_map(fn (?string $value) => $value ?? '(none)', $values));

        return $counts === [] ? 0 : max($counts);
    }
}
