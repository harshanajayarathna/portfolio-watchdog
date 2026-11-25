<?php

namespace App\Http\Controllers;

use App\Models\EvalRun;
use App\Watchdog\Evals\EvalRunner;
use App\Watchdog\Evals\EvalScenarios;
use App\Watchdog\Exceptions\ClaudeConfigurationError;
use App\Watchdog\Exceptions\EvalsAlreadyRunning;
use App\Watchdog\PortfolioClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EvalController extends Controller
{
    public function index(Request $request): Response
    {
        $selected = $request->integer('run')
            ? EvalRun::query()->find($request->integer('run'))
            : EvalRun::query()->latest('id')->first();

        $history = EvalRun::query()
            ->latest('id')
            ->limit(20)
            ->get(['id', 'model', 'prompt_version', 'repeat', 'only', 'scenarios_total', 'scenarios_passed', 'created_at'])
            ->map(fn (EvalRun $run) => [
                'id' => $run->id,
                'model' => $run->model,
                'prompt_version' => $run->prompt_version,
                'only' => $run->only,
                'repeat' => $run->repeat,
                'passed' => $run->scenarios_passed,
                'total' => $run->scenarios_total,
                'date' => PortfolioClock::local($run->created_at)->format('j M Y, g:i a'),
            ]);

        return Inertia::render('evals/Index', [
            'run' => $selected === null ? null : $this->present($selected),
            'history' => $history,
            'scenarioCount' => count(EvalScenarios::load()->scenarios),
        ]);
    }

    public function store(Request $request, EvalRunner $runner): RedirectResponse
    {
        // ~19 calls at ~6 seconds each. (A production version would queue this.)
        set_time_limit(900);

        try {
            $run = $runner->run(EvalScenarios::load(), user: $request->user());
        } catch (ClaudeConfigurationError|EvalsAlreadyRunning $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back();
        }

        Inertia::flash('toast', [
            'type' => $run->scenarios_passed === $run->scenarios_total ? 'success' : 'info',
            'message' => "Evals complete: {$run->scenarios_passed}/{$run->scenarios_total} passed.",
        ]);

        return to_route('evals.index', ['run' => $run->id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(EvalRun $run): array
    {
        return [
            'id' => $run->id,
            'model' => $run->model,
            'prompt_version' => $run->prompt_version,
            'repeat' => $run->repeat,
            'only' => $run->only,
            'passed' => $run->scenarios_passed,
            'total' => $run->scenarios_total,
            'input_tokens' => $run->input_tokens,
            'output_tokens' => $run->output_tokens,
            'cost_estimate' => (float) $run->cost_estimate,
            'duration_seconds' => round($run->duration_ms / 1000, 1),
            'date' => PortfolioClock::local($run->created_at)->format('l j F Y, g:i a'),
            'results' => $run->results,
        ];
    }
}
