<?php

use App\Enums\SignalStatus;
use App\Models\ActivityLog;
use App\Models\Property;
use App\Models\ProposedAction;
use App\Models\Signal;
use App\Models\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->travelTo(scanDate());

    // Two problems: an overdue inspection and a lease ending soon.
    Property::factory()->create(['next_inspection_due' => scanDate()->subDays(7)]);
    Tenant::factory()->create(['lease_end' => scanDate()->addDays(40)]);
});

it('runs the rule checks, asks the AI about each new issue and stores the actions', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal()))]);

    $this->artisan('watchdog:scan')
        ->expectsOutputToContain('inspection_due @')
        ->expectsOutputToContain('lease_expiry @')
        ->expectsOutputToContain('Action 1: text_tenant (requires approval)')
        ->expectsOutputToContain('Found 2 issues (2 new, 0 already known). AI reasoned about 2; 0 need human review.')
        ->assertSuccessful();

    expect(Signal::where('status', SignalStatus::Reasoned)->count())->toBe(2)
        ->and(ProposedAction::count())->toBe(2);
});

it('logs each run with its counts', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal()))]);

    $this->artisan('watchdog:scan')->assertSuccessful();

    expect(ActivityLog::where('event', 'scan_completed')->sole()->context)->toMatchArray([
        'signals_found' => 2,
        'new_signals' => 2,
        'duplicates_skipped' => 0,
        'reasoned' => 2,
        'needs_review' => 0,
        'left_for_next_run' => 0,
    ]);
});

it('does not duplicate signals or call the AI again when run twice', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal()))]);

    $this->artisan('watchdog:scan')->assertSuccessful();
    $this->artisan('watchdog:scan')
        ->expectsOutputToContain('Found 2 issues (0 new, 2 already known). AI reasoned about 0')
        ->assertSuccessful();

    expect(Signal::count())->toBe(2)
        ->and(ProposedAction::count())->toBe(2);
    Http::assertSentCount(2);
});

it('carries on with the next issue when the AI fails on one', function () {
    Http::fake(['api.anthropic.com/*' => Http::sequence()
        ->push(claudeBody('not json'))
        ->push(claudeBody('still not json'))
        ->push(claudeBody(validProposal()))]);

    $this->artisan('watchdog:scan')
        ->expectsOutputToContain('Needs human review')
        ->expectsOutputToContain('AI reasoned about 1; 1 need human review.')
        ->assertSuccessful();

    expect(Signal::where('status', SignalStatus::NeedsReview)->count())->toBe(1)
        ->and(Signal::where('status', SignalStatus::Reasoned)->count())->toBe(1);
});

it('stops with a clear error on an invalid API key, then catches up on the next run', function () {
    Http::fake(['api.anthropic.com/*' => Http::sequence()
        ->push(claudeError('authentication_error', 'invalid x-api-key'), 401)
        ->push(claudeBody(validProposal()))
        ->push(claudeBody(validProposal()))]);

    $this->artisan('watchdog:scan')
        ->expectsOutputToContain('Check ANTHROPIC_API_KEY')
        ->expectsOutputToContain('2 issue(s) are saved and will be assessed on the next run.')
        ->assertFailed();

    expect(Signal::where('status', SignalStatus::New)->count())->toBe(2)
        ->and(ActivityLog::where('event', 'scan_stopped')->exists())->toBeTrue();

    // Key fixed: the next run reasons about the signals the first run left behind.
    $this->artisan('watchdog:scan')
        ->expectsOutputToContain('Found 2 issues (0 new, 2 already known). AI reasoned about 2')
        ->assertSuccessful();

    expect(Signal::where('status', SignalStatus::Reasoned)->count())->toBe(2);
    Http::assertSentCount(3);
});

it('refuses to start while another scan is running', function () {
    Http::fake();
    $lock = Cache::lock('watchdog:run', 60);
    $lock->get();

    $this->artisan('watchdog:scan')
        ->expectsOutputToContain('A scan is already running')
        ->assertFailed();

    expect(Signal::count())->toBe(0);
    Http::assertNothingSent();

    $lock->release();
});
