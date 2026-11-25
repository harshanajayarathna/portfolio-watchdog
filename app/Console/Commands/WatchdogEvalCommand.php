<?php

namespace App\Console\Commands;

use App\Watchdog\Evals\EvalRunner;
use App\Watchdog\Evals\EvalScenarios;
use App\Watchdog\Exceptions\ClaudeConfigurationError;
use App\Watchdog\Exceptions\EvalsAlreadyRunning;
use Illuminate\Console\Command;
use InvalidArgumentException;

class WatchdogEvalCommand extends Command
{
    protected $signature = 'watchdog:eval
        {--repeat=1 : Run each scenario this many times to check consistency}
        {--only= : Run a single scenario by name}';

    protected $description = 'Run the evaluation scenarios through the real model (costs API credits)';

    public function handle(EvalRunner $runner): int
    {
        try {
            $suite = EvalScenarios::load();
            $only = $this->option('only');
            $suite = is_string($only) ? $suite->only($only) : $suite;
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $repeat = max(1, (int) $this->option('repeat'));
        $calls = count($suite->scenarios) * $repeat;
        $this->info("Running {$calls} scenario calls against the real model (".count($suite->scenarios)." scenarios × {$repeat})...");

        try {
            $run = $runner->run($suite, $repeat, only: is_string($only) ? $only : null, afterEachScenario: fn (array $result) => $this->printScenario($result, $repeat));
        } catch (ClaudeConfigurationError|EvalsAlreadyRunning $e) {
            $this->error("Stopped: {$e->getMessage()}");

            return self::FAILURE;
        }

        $this->newLine();
        $this->line("<options=bold>Score: {$run->scenarios_passed}/{$run->scenarios_total}</>");
        $this->line("Model {$run->model} · prompt {$run->prompt_version}");
        $this->line(sprintf(
            'Tokens: %s in / %s out · cost estimate: $%.4f USD · time: %.1fs',
            number_format($run->input_tokens),
            number_format($run->output_tokens),
            (float) $run->cost_estimate,
            $run->duration_ms / 1000,
        ));

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function printScenario(array $result, int $repeat): void
    {
        $this->line($result['passed'] ? "  <fg=green>✓</> {$result['name']}" : "  <fg=red>✗</> {$result['name']}");

        if ($repeat > 1) {
            $consistency = $result['consistency'];
            $this->line(sprintf(
                '      passed %d/%d runs · priority stable %d/%d · actions stable %d/%d',
                $consistency['passed_runs'], $repeat,
                $consistency['priority_stable'], $repeat,
                $consistency['actions_stable'], $repeat,
            ));
        }

        // Each distinct failure reason once, even if several repeats hit it.
        $failures = [];
        foreach ($result['runs'] as $run) {
            foreach ($run['checks'] as $check) {
                if (! $check['passed']) {
                    $failures["{$check['name']}: {$check['detail']}"] = true;
                }
            }
        }

        foreach (array_keys($failures) as $failure) {
            $this->line("      <fg=red>{$failure}</>");
        }

        if ($result['review_note'] !== null) {
            $this->line("      <fg=yellow>Review by a human: {$result['review_note']}</>");
        }
    }
}
