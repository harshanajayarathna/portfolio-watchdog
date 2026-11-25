<?php

namespace App\Http\Controllers;

use App\Enums\ActionStatus;
use App\Enums\Priority;
use App\Enums\SignalStatus;
use App\Http\Resources\IssueResource;
use App\Models\Property;
use App\Models\ProposedAction;
use App\Models\Signal;
use App\Watchdog\DemoReset;
use App\Watchdog\PortfolioClock;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

class IssuesController extends Controller
{
    /**
     * "Today's issues": everything still open, plus anything resolved today.
     */
    public function index(): Response
    {
        $startOfToday = PortfolioClock::startOfToday();

        $signals = Signal::query()
            ->with(['property', 'tenant', 'proposedActions.decider'])
            ->get()
            ->filter(fn (Signal $signal) => ! $signal->isResolved() || $signal->resolvedAt()?->gte($startOfToday))
            ->sortBy([
                fn (Signal $a, Signal $b) => $this->displayOrder($a) <=> $this->displayOrder($b),
                fn (Signal $a, Signal $b) => $b->detected_at <=> $a->detected_at,
            ])
            ->values();

        return Inertia::render('issues/Index', [
            'issues' => IssueResource::collection($signals)->resolve(),
            'stats' => $this->stats($startOfToday),
            'propertyCount' => Property::count(),
            'demoResetEnabled' => DemoReset::isEnabled(),
        ]);
    }

    /**
     * Open issues first (most urgent at the top), resolved ones last.
     */
    private function displayOrder(Signal $signal): int
    {
        return match (true) {
            $signal->isResolved() => 9,
            // The AI couldn't assess it, so we don't know how serious it is: show it first.
            $signal->status === SignalStatus::NeedsReview => 0,
            $signal->priority === Priority::High => 1,
            $signal->priority === Priority::Medium => 2,
            $signal->priority === Priority::Low => 3,
            // Not assessed yet (a scan stopped before reaching it).
            default => 4,
        };
    }

    /**
     * @return array<string, int>
     */
    private function stats(CarbonImmutable $startOfToday): array
    {
        $decidedToday = ProposedAction::query()->where('decided_at', '>=', $startOfToday);

        return [
            'issues_today' => Signal::query()->where('detected_at', '>=', $startOfToday)->count(),
            'awaiting_approval' => ProposedAction::query()
                ->where('status', ActionStatus::Pending)
                ->where('requires_approval', true)
                ->count(),
            'approved_today' => (clone $decidedToday)->whereIn('status', [ActionStatus::Approved, ActionStatus::Edited])->count(),
            'dismissed_today' => (clone $decidedToday)->where('status', ActionStatus::Dismissed)->count(),
        ];
    }
}
