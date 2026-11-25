<?php

namespace App\Console\Commands;

use App\Enums\SignalStatus;
use App\Models\ProposedAction;
use App\Models\Signal;
use App\Watchdog\ActivityLogger;
use App\Watchdog\Exceptions\ClaudeConfigurationError;
use App\Watchdog\SignalProcessor;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

class WatchdogReasonCommand extends Command
{
    protected $signature = 'watchdog:reason';

    protected $description = 'Send every new signal to Claude and store the proposed actions';

    public function handle(SignalProcessor $processor, ActivityLogger $logger): int
    {
        $signals = Signal::query()
            ->where('status', SignalStatus::New)
            ->with(['property', 'tenant'])
            ->get();

        if ($signals->isEmpty()) {
            $this->info('No new signals to reason about.');

            return self::SUCCESS;
        }

        foreach ($signals as $signal) {
            $this->newLine();
            $this->line("<options=bold>{$signal->type->value}</> @ {$signal->property->fullAddress()}");

            try {
                $actions = $processor->process($signal);
            } catch (ClaudeConfigurationError $e) {
                $logger->log('reasoning_stopped', $e->getMessage());
                $this->error("Stopped: {$e->getMessage()}");

                return self::FAILURE;
            }

            $actions === null
                ? $this->warn('  Needs human review: the AI failed twice. See the activity log for details.')
                : $this->printResult($signal, $actions);
        }

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, ProposedAction>  $actions
     */
    private function printResult(Signal $signal, Collection $actions): void
    {
        $this->line("  Priority:  <options=bold>{$signal->priority?->value}</>");
        $this->line("  Summary:   {$signal->summary}");
        $this->line("  Reasoning: {$signal->reasoning}");

        foreach ($actions as $action) {
            $approval = $action->requires_approval ? 'requires approval' : 'no approval needed';

            $this->newLine();
            $this->line("  Action {$action->position}: <options=bold>{$action->action_type->value}</> ({$approval})");

            if ($action->draft_message !== null) {
                $this->line('    '.str_replace("\n", "\n    ", $action->draft_message));
            }
        }
    }
}
