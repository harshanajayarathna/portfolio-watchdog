<?php

namespace App\Watchdog;

use App\Enums\SignalStatus;
use App\Models\Signal;
use App\Watchdog\Data\RunResult;
use App\Watchdog\Exceptions\ClaudeConfigurationError;
use App\Watchdog\Exceptions\ScanAlreadyRunning;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * One full run: rule checks, then AI reasoning for every new signal.
 *
 * Used by both `php artisan watchdog:scan` (daily schedule) and the dashboard's
 * "Run scan now" button, so there is a single code path.
 */
class WatchdogRun
{
    /** Shared with DemoReset, so a reset can't happen during a scan. */
    public const LOCK_NAME = 'watchdog:run';

    /** Longer than a run should ever take, so a crashed run can't hold the lock forever. */
    private const LOCK_SECONDS = 900;

    public function __construct(
        private WatchdogScanner $scanner,
        private SignalProcessor $processor,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  (Closure(Signal): void)|null  $afterEachSignal  For live progress output. The signal's status
     *                                                         says whether it was reasoned or needs human review.
     *
     * @throws ScanAlreadyRunning
     */
    public function run(?Closure $afterEachSignal = null): RunResult
    {
        // Two overlapping runs could both send the same new signal to the AI.
        $lock = Cache::lock(self::LOCK_NAME, self::LOCK_SECONDS);

        if (! $lock->get()) {
            throw new ScanAlreadyRunning;
        }

        try {
            return $this->runWithLock($afterEachSignal);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  (Closure(Signal): void)|null  $afterEachSignal
     */
    private function runWithLock(?Closure $afterEachSignal): RunResult
    {
        $scan = $this->scanner->scan(PortfolioClock::today());

        // Every "new" signal, not just this scan's: picks up any left by a run that stopped early.
        $signals = Signal::query()
            ->where('status', SignalStatus::New)
            ->with(['property', 'tenant'])
            ->orderBy('id')
            ->get();

        $reasoned = 0;
        $needsReview = 0;
        $stoppedReason = null;

        foreach ($signals as $signal) {
            try {
                $actions = $this->processor->process($signal);
            } catch (ClaudeConfigurationError $e) {
                // Every remaining signal would fail the same way, so stop; they stay "new".
                $stoppedReason = $e->getMessage();
                break;
            }

            $actions === null ? $needsReview++ : $reasoned++;

            if ($afterEachSignal !== null) {
                $afterEachSignal($signal);
            }
        }

        $result = new RunResult(
            scan: $scan,
            reasoned: $reasoned,
            needsReview: $needsReview,
            leftForNextRun: $signals->count() - $reasoned - $needsReview,
            stoppedReason: $stoppedReason,
        );

        $this->logger->log(
            event: $result->stopped() ? 'scan_stopped' : 'scan_completed',
            description: $result->stopped() ? "Scan stopped: {$stoppedReason}" : $result->description(),
            context: $result->toArray(),
        );

        return $result;
    }
}
