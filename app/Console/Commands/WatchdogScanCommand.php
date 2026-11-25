<?php

namespace App\Console\Commands;

use App\Enums\SignalStatus;
use App\Models\Signal;
use App\Watchdog\Exceptions\ScanAlreadyRunning;
use App\Watchdog\PortfolioClock;
use App\Watchdog\WatchdogRun;
use Illuminate\Console\Command;

class WatchdogScanCommand extends Command
{
    protected $signature = 'watchdog:scan';

    protected $description = 'Run the rule checks, then ask Claude to assess every new issue';

    public function handle(WatchdogRun $run): int
    {
        $this->info('Scanning the portfolio for '.PortfolioClock::today()->toFormattedDateString().' (NZ)...');

        try {
            $result = $run->run(fn (Signal $signal) => $this->printSignal($signal));
        } catch (ScanAlreadyRunning $e) {
            $this->warn($e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->line($result->description());

        if ($result->stopped()) {
            $this->error("Stopped: {$result->stoppedReason}");
            $this->line("{$result->leftForNextRun} issue(s) are saved and will be assessed on the next run.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function printSignal(Signal $signal): void
    {
        $this->newLine();
        $this->line("<options=bold>{$signal->type->value}</> @ {$signal->property->fullAddress()}");

        if ($signal->status === SignalStatus::NeedsReview) {
            $this->warn('  Needs human review: the AI failed twice. See the activity log for details.');

            return;
        }

        $this->line("  Priority:  <options=bold>{$signal->priority?->value}</>");
        $this->line("  Summary:   {$signal->summary}");
        $this->line("  Reasoning: {$signal->reasoning}");

        foreach ($signal->proposedActions as $action) {
            $approval = $action->requires_approval ? 'requires approval' : 'no approval needed';

            $this->newLine();
            $this->line("  Action {$action->position}: <options=bold>{$action->action_type->value}</> ({$approval})");

            if ($action->draft_message !== null) {
                $this->line('    '.str_replace("\n", "\n    ", $action->draft_message));
            }
        }
    }
}
