<?php

namespace App\Http\Controllers;

use App\Watchdog\Data\RunResult;
use App\Watchdog\Exceptions\ScanAlreadyRunning;
use App\Watchdog\WatchdogRun;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ScanController extends Controller
{
    /**
     * "Run scan now": the same run as the daily schedule.
     */
    public function store(WatchdogRun $run): RedirectResponse
    {
        // The AI takes ~5 seconds per new issue, which can exceed PHP's default 30-second limit.
        // (In production this would be a queued job; synchronous keeps the demo simple.)
        set_time_limit(300);

        try {
            $result = $run->run();
        } catch (ScanAlreadyRunning $e) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => $e->getMessage()]);

            return back();
        }

        Inertia::flash([
            'toast' => $this->toast($result),
            // Lets the page highlight the issues this scan found.
            'newIssueIds' => $result->scan->newSignals->pluck('id')->all(),
        ]);

        return to_route('dashboard');
    }

    /**
     * @return array{type: string, message: string}
     */
    private function toast(RunResult $result): array
    {
        if ($result->stopped()) {
            return ['type' => 'error', 'message' => "Scan stopped: {$result->stoppedReason}"];
        }

        $new = $result->scan->newSignals->count();

        return match (true) {
            $new === 0 => ['type' => 'success', 'message' => 'Scan complete: no new issues.'],
            $result->needsReview > 0 => ['type' => 'warning', 'message' => "Scan complete: {$new} new issues, {$result->needsReview} need manual review."],
            default => ['type' => 'success', 'message' => "Scan complete: {$new} new ".str('issue')->plural($new).' assessed.'],
        };
    }
}
