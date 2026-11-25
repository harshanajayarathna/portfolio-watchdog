<?php

use App\Enums\ActionStatus;
use App\Enums\SignalStatus;
use App\Enums\SignalType;
use App\Models\ActivityLog;
use App\Models\Signal;
use App\Models\Tenant;
use App\Watchdog\Exceptions\ClaudeConfigurationError;
use App\Watchdog\SignalProcessor;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->travelTo(scanDate());

    $tenant = Tenant::factory()->create([
        'name' => 'Sam Tenant',
        'email' => 'sam@example.com',
        'phone' => '021 555 0142',
    ]);

    $this->signal = Signal::factory()->create([
        'type' => SignalType::LateRent,
        'property_id' => $tenant->property_id,
        'tenant_id' => $tenant->id,
        'facts' => ['days_late' => 3],
    ]);
});

it('stores a pending proposed action and marks the signal reasoned', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal()))]);

    $action = app(SignalProcessor::class)->process($this->signal);

    expect($action->status)->toBe(ActionStatus::Pending)
        ->and($action->summary)->toBe(validProposal()['summary'])
        ->and($action->requires_approval)->toBeTrue() // late rent always needs approval
        ->and($this->signal->fresh()->status)->toBe(SignalStatus::Reasoned);
});

it('marks the signal for human review when the AI fails twice', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody('not json'))]);

    $action = app(SignalProcessor::class)->process($this->signal);

    expect($action)->toBeNull()
        ->and($this->signal->fresh()->status)->toBe(SignalStatus::NeedsReview)
        ->and($this->signal->proposedAction()->exists())->toBeFalse()
        ->and(ActivityLog::where('event', 'signal_needs_review')->first()->context['errors'])->toHaveCount(2);
});

it('leaves the signal untouched when the API is misconfigured', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeError('authentication_error', 'invalid x-api-key'), 401)]);

    expect(fn () => app(SignalProcessor::class)->process($this->signal))->toThrow(ClaudeConfigurationError::class);
    expect($this->signal->fresh()->status)->toBe(SignalStatus::New);
});

it('shares names with the AI but never emails or phone numbers', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal()))]);

    app(SignalProcessor::class)->process($this->signal);

    $ownerEmail = $this->signal->property->owner_email;

    Http::assertSent(fn (Request $request) => str_contains($request['messages'][0]['content'], 'Sam Tenant')
        && ! str_contains($request['messages'][0]['content'], 'sam@example.com')
        && ! str_contains($request['messages'][0]['content'], '021 555 0142')
        && ! str_contains($request['messages'][0]['content'], $ownerEmail));
});
