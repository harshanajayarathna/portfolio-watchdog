<?php

namespace App\Console\Commands;

use App\Enums\SignalStatus;
use App\Models\ProposedAction;
use App\Models\Signal;
use App\Watchdog\ActivityLogger;
use App\Watchdog\Exceptions\ClaudeConfigurationError;
use App\Watchdog\SignalProcessor;
use Illuminate\Console\Command;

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
                $action = $processor->process($signal);
            } catch (ClaudeConfigurationError $e) {
                $logger->log('reasoning_stopped', $e->getMessage());
                $this->error("Stopped: {$e->getMessage()}");

                return self::FAILURE;
            }

            $action === null
                ? $this->warn('  Needs human review: the AI failed twice. See the activity log for details.')
                : $this->printAction($action);
        }

        return self::SUCCESS;
    }

    private function printAction(ProposedAction $action): void
    {
        $approval = $action->requires_approval ? 'requires approval' : 'no approval needed';

        $this->line("  Priority: <options=bold>{$action->priority->value}</>  |  Action: {$action->action_type->value}  |  {$approval}");
        $this->line("  Summary:   {$action->summary}");
        $this->line("  Reasoning: {$action->reasoning}");

        if ($action->draft_message !== null) {
            $this->line('  Draft message:');
            $this->line('    '.str_replace("\n", "\n    ", $action->draft_message));
        }
    }
}
