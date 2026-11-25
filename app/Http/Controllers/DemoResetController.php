<?php

namespace App\Http\Controllers;

use App\Watchdog\DemoReset;
use App\Watchdog\Exceptions\ScanAlreadyRunning;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DemoResetController extends Controller
{
    public function store(Request $request, DemoReset $reset): RedirectResponse
    {
        abort_unless(DemoReset::isEnabled(), 403, 'Demo reset is disabled.');

        try {
            $reset->reset($request->user());
        } catch (ScanAlreadyRunning $e) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => $e->getMessage()]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Demo data reset. Run a scan to find issues.']);

        return to_route('dashboard');
    }
}
