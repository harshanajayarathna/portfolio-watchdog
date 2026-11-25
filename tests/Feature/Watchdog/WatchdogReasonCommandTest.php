<?php

use App\Enums\SignalStatus;
use App\Models\Signal;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->travelTo(scanDate());
});

it('reasons about every new signal and prints the proposals', function () {
    Signal::factory()->count(2)->create();
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal([
        'actions' => [draftAction('text_tenant', 'Hi Sam'), draftAction('email_owner', 'Subject: Arrears')],
    ])))]);

    $this->artisan('watchdog:reason')
        ->expectsOutputToContain('Summary:   '.validProposal()['summary'])
        ->expectsOutputToContain('Action 1: text_tenant (requires approval)')
        ->expectsOutputToContain('Action 2: email_owner (requires approval)')
        ->assertSuccessful();

    expect(Signal::where('status', SignalStatus::Reasoned)->count())->toBe(2);
});

it('stops with a clear error on an invalid API key instead of marking signals for review', function () {
    Signal::factory()->count(3)->create();
    Http::fake(['api.anthropic.com/*' => Http::response(claudeError('authentication_error', 'invalid x-api-key'), 401)]);

    $this->artisan('watchdog:reason')
        ->expectsOutputToContain('Check ANTHROPIC_API_KEY')
        ->assertFailed();

    Http::assertSentCount(1);
    expect(Signal::where('status', SignalStatus::New)->count())->toBe(3)
        ->and(Signal::where('status', SignalStatus::NeedsReview)->count())->toBe(0);
});

it('says so when there is nothing to do', function () {
    $this->artisan('watchdog:reason')
        ->expectsOutputToContain('No new signals')
        ->assertSuccessful();
});
