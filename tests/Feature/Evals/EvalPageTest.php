<?php

use App\Models\EvalRun;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

function storedRun(int $passed, string $promptVersion): EvalRun
{
    return EvalRun::create([
        'model' => 'claude-sonnet-5-5',
        'prompt_version' => $promptVersion,
        'scenarios_total' => 19,
        'scenarios_passed' => $passed,
        'input_tokens' => 45000,
        'output_tokens' => 9000,
        'cost_estimate' => 0.18,
        'duration_ms' => 118000,
        'results' => [['name' => 'late_rent_reliable_3_days', 'category' => 'planted', 'passed' => true]],
    ]);
}

it('sends guests to the login page', function () {
    auth()->logout();

    $this->get(route('evals.index'))->assertRedirect(route('login'));
});

it('shows the latest run and the history', function () {
    $older = storedRun(15, 'aaaa1111');
    $latest = storedRun(17, 'bbbb2222');

    $this->get(route('evals.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('evals/Index')
        ->where('run.id', $latest->id)
        ->where('run.passed', 17)
        ->where('run.total', 19)
        ->where('run.prompt_version', 'bbbb2222')
        ->where('run.cost_estimate', 0.18)
        ->where('run.duration_seconds', 118)
        ->where('run.results.0.name', 'late_rent_reliable_3_days')
        ->has('history', 2)
        ->where('history.0.id', $latest->id)
        ->where('history.1.id', $older->id)
        ->where('scenarioCount', 19));
});

it('can show an earlier run from the history', function () {
    $older = storedRun(15, 'aaaa1111');
    storedRun(17, 'bbbb2222');

    $this->get(route('evals.index', ['run' => $older->id]))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('run.id', $older->id)
        ->where('run.prompt_version', 'aaaa1111'));
});

it('shows an empty state before the first run', function () {
    $this->get(route('evals.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('run', null)
        ->has('history', 0));
});

it('runs every scenario from the page and shows the new run', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal()))]);

    $response = $this->post(route('evals.store'));

    $run = EvalRun::sole();
    $response->assertRedirect(route('evals.index', ['run' => $run->id]))
        ->assertInertiaFlash('toast.message', "Evals complete: {$run->scenarios_passed}/19 passed.");

    expect($run->scenarios_total)->toBe(19)
        ->and($run->user_id)->toBe(auth()->id());
    Http::assertSentCount(19);
});
