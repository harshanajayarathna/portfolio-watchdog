<?php

namespace App\Http\Controllers;

use App\Enums\SignalStatus;
use App\Models\Signal;
use App\Watchdog\ActionDecisions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * "Mark as reviewed" for an issue the AI couldn't assess.
 */
class IssueReviewController extends Controller
{
    public function store(Request $request, Signal $signal, ActionDecisions $decisions): RedirectResponse
    {
        abort_unless($signal->status === SignalStatus::NeedsReview, 409, 'Only issues that need manual review can be marked as reviewed.');

        $decisions->markReviewed($signal, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Marked as reviewed.']);

        return back();
    }
}
