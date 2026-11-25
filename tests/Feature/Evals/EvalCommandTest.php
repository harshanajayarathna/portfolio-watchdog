<?php

use App\Models\EvalRun;
use Illuminate\Support\Facades\Http;

/** A correct answer for the compliance_overdue_5_days scenario. */
function overdueComplianceAnswer(): array
{
    return validProposal([
        'priority' => 'high',
        'summary' => 'Healthy Homes compliance is 5 days overdue.',
        'actions' => [draftAction('email_owner', 'Subject: Overdue compliance\nHi Olivia, compliance was due on 20 November. [Property Manager]')],
    ]);
}

it('runs one scenario and prints the score, tokens and cost estimate', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(overdueComplianceAnswer()))]);

    $this->artisan('watchdog:eval', ['--only' => 'compliance_overdue_5_days'])
        ->expectsOutputToContain('✓ compliance_overdue_5_days')
        ->expectsOutputToContain('Score: 1/1')
        // One expectation per printed line: Laravel matches each against a separate write.
        ->expectsOutputToContain('Tokens: 1,200 in / 350 out · cost estimate: $0.0059 USD')
        ->assertSuccessful();

    expect(EvalRun::sole()->only)->toBe('compliance_overdue_5_days');
});

it('prints the reason for each failure', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal()))]);

    $this->artisan('watchdog:eval', ['--only' => 'compliance_overdue_5_days'])
        ->expectsOutputToContain('✗ compliance_overdue_5_days')
        ->expectsOutputToContain('priority: Expected high, got low.')
        ->expectsOutputToContain('actions: Expected {email_owner}, got {text_tenant}.')
        ->expectsOutputToContain('Score: 0/1')
        ->assertSuccessful();
});

it('reports consistency with --repeat', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(overdueComplianceAnswer()))]);

    $this->artisan('watchdog:eval', ['--only' => 'compliance_overdue_5_days', '--repeat' => 3])
        ->expectsOutputToContain('passed 3/3 runs · priority stable 3/3 · actions stable 3/3')
        ->assertSuccessful();

    Http::assertSentCount(3);
});

it('shows the human-review note for the lease deadline scenario', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal()))]);

    $this->artisan('watchdog:eval', ['--only' => 'lease_notice_deadline_passed'])
        ->expectsOutputToContain('Review by a human:')
        ->assertSuccessful();
});

it('rejects an unknown scenario name without calling the API', function () {
    Http::fake();

    $this->artisan('watchdog:eval', ['--only' => 'nope'])
        ->expectsOutputToContain('No scenario named "nope"')
        ->assertFailed();

    Http::assertNothingSent();
});

it('stops with a clear error on an invalid API key', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeError('authentication_error', 'invalid x-api-key'), 401)]);

    $this->artisan('watchdog:eval', ['--only' => 'compliance_overdue_5_days'])
        ->expectsOutputToContain('Check ANTHROPIC_API_KEY')
        ->assertFailed();
});
