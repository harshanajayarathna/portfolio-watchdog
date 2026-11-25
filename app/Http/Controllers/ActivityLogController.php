<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Watchdog\PortfolioClock;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityLogController extends Controller
{
    /** Filter tabs on the page, and the events each one shows. */
    private const FILTERS = [
        'scans' => ['scan_completed', 'scan_stopped', 'demo_reset'],
        'ai' => ['ai_call', 'signal_needs_review', 'eval_run'],
        'decisions' => ['action_approved', 'action_edited_and_approved', 'action_dismissed', 'signal_reviewed'],
    ];

    public function index(Request $request): Response
    {
        $filter = $request->query('filter');
        $filter = is_string($filter) && array_key_exists($filter, self::FILTERS) ? $filter : 'all';
        $events = self::FILTERS[$filter] ?? null;

        $entries = ActivityLog::query()
            ->with(['user', 'signal.property'])
            ->when($events !== null, fn ($query) => $query->whereIn('event', $events))
            ->latest('id')
            ->paginate(40)
            ->withQueryString()
            ->through(fn (ActivityLog $entry) => $this->present($entry));

        return Inertia::render('activity/Index', [
            'entries' => $entries,
            'filter' => $filter,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ActivityLog $entry): array
    {
        $at = PortfolioClock::local($entry->created_at);

        return [
            'id' => $entry->id,
            'event' => $entry->event,
            'category' => $this->category($entry->event),
            'description' => $entry->description,
            'time' => $at->format('g:i a'),
            'date_key' => $at->toDateString(),
            'date_label' => $at->format('l j F Y'),
            'user' => $entry->user?->name,
            'property' => $entry->signal?->property->address,
            'issue_type' => $entry->signal?->type->label(),
            'context' => $entry->context ?? [],
        ];
    }

    private function category(string $event): string
    {
        foreach (self::FILTERS as $category => $events) {
            if (in_array($event, $events, true)) {
                return $category;
            }
        }

        return 'other';
    }
}
