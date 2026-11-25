<?php

use App\Models\ActivityLog;
use App\Models\EvalRun;
use App\Watchdog\Evals\EvalRunner;
use App\Watchdog\Evals\EvalScenario;
use App\Watchdog\Evals\EvalScenarios;
use App\Watchdog\Exceptions\ClaudeConfigurationError;
use App\Watchdog\Exceptions\EvalsAlreadyRunning;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Two late-rent scenarios: one that validProposal() passes, one it fails (wants high).
 */
function testSuite(): EvalScenarios
{
    $scenario = fn (string $name, array $priorities) => EvalScenario::fromArray([
        'name' => $name,
        'category' => 'edge',
        'description' => "Scenario {$name}",
        'type' => 'late_rent',
        'context' => ['property' => '1 Test Street', 'owner_name' => 'Helen Marsh', 'tenant' => ['name' => 'Sam Taylor']],
        'facts' => ['tenant_first_name' => 'Sam', 'days_late' => 3],
        'accepted_priorities' => $priorities,
        'accepted_action_sets' => [['text_tenant']],
        'requires_approval' => true,
    ]);

    return new EvalScenarios(CarbonImmutable::parse('2026-11-25'), [
        $scenario('passes', ['low']),
        $scenario('fails', ['high']),
    ]);
}

it('runs each scenario through the reasoner and stores the scored run', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal()))]);

    $run = app(EvalRunner::class)->run(testSuite());

    expect($run->scenarios_total)->toBe(2)
        ->and($run->scenarios_passed)->toBe(1)
        ->and($run->model)->toBe('claude-sonnet-5-5')
        ->and($run->prompt_version)->toHaveLength(8)
        ->and($run->input_tokens)->toBe(2400) // 1,200 per call
        ->and($run->output_tokens)->toBe(700)
        ->and((float) $run->cost_estimate)->toBe((2400 * 2 + 700 * 10) / 1_000_000)
        ->and($run->results[0]['passed'])->toBeTrue()
        ->and($run->results[1]['passed'])->toBeFalse()
        ->and($run->results[1]['runs'][0]['checks'][0])->toBe([
            'name' => 'priority',
            'passed' => false,
            'detail' => 'Expected high, got low.',
        ])
        ->and($run->results[1]['runs'][0]['output']['summary'])->toBe(validProposal()['summary'])
        ->and($run->results[1]['expected']['priorities'])->toBe(['high']);

    expect(EvalRun::count())->toBe(1);
});

it('records the run once in the activity log, not every AI call', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal()))]);

    app(EvalRunner::class)->run(testSuite());

    expect(ActivityLog::pluck('event')->all())->toBe(['eval_run'])
        ->and(ActivityLog::sole()->description)->toStartWith('Evals: 1/2 scenarios passed');
});

it('repeats scenarios and reports how consistent the answers were', function () {
    Http::fake(['api.anthropic.com/*' => Http::sequence()
        ->push(claudeBody(validProposal()))
        ->push(claudeBody(validProposal(['priority' => 'medium'])))
        ->push(claudeBody(validProposal()))]);

    $run = app(EvalRunner::class)->run(testSuite()->only('passes'), repeat: 3, only: 'passes');

    expect($run->repeat)->toBe(3)
        ->and($run->only)->toBe('passes')
        ->and($run->results[0]['consistency'])->toBe([
            'runs' => 3,
            'passed_runs' => 2,
            'priority_stable' => 2,
            'actions_stable' => 3,
        ])
        ->and($run->results[0]['passed'])->toBeFalse(); // a scenario passes only if every run passed
});

it('fails a scenario when the AI gives no valid answer twice', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody('not json'))]);

    $run = app(EvalRunner::class)->run(testSuite()->only('passes'));

    expect($run->results[0]['passed'])->toBeFalse()
        ->and($run->results[0]['runs'][0]['checks'][0]['name'])->toBe('valid_output')
        ->and($run->results[0]['runs'][0]['output'])->toBeNull();
});

it('stops without storing anything on an invalid API key', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeError('authentication_error', 'invalid x-api-key'), 401)]);

    expect(fn () => app(EvalRunner::class)->run(testSuite()))->toThrow(ClaudeConfigurationError::class);
    expect(EvalRun::count())->toBe(0);
});

it('refuses to start while another eval run is in progress', function () {
    Http::fake();
    $lock = Cache::lock('watchdog:eval', 60);
    $lock->get();

    expect(fn () => app(EvalRunner::class)->run(testSuite()))->toThrow(EvalsAlreadyRunning::class);
    Http::assertNothingSent();

    $lock->release();
});
