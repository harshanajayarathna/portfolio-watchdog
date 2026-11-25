<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApproveActionRequest;
use App\Models\ProposedAction;
use App\Watchdog\ActionDecisions;
use App\Watchdog\Exceptions\ActionAlreadyDecided;
use App\Watchdog\Exceptions\MessageHasPlaceholders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProposedActionController extends Controller
{
    public function approve(ApproveActionRequest $request, ProposedAction $action, ActionDecisions $decisions): RedirectResponse
    {
        try {
            $feedback = $decisions->approve($action, $request->user(), $request->validated('message'));
        } catch (ActionAlreadyDecided $e) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => $e->getMessage()]);

            return back();
        } catch (MessageHasPlaceholders $e) {
            // Shown under the message, which the page switches to edit mode.
            throw ValidationException::withMessages(['message' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $feedback]);

        return back();
    }

    public function dismiss(Request $request, ProposedAction $action, ActionDecisions $decisions): RedirectResponse
    {
        try {
            $decisions->dismiss($action, $request->user());
        } catch (ActionAlreadyDecided $e) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => $e->getMessage()]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'info', 'message' => "{$action->action_type->label()} dismissed."]);

        return back();
    }
}
