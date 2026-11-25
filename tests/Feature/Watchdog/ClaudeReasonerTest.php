<?php

use App\Enums\ActionType;
use App\Enums\Priority;
use App\Enums\SignalType;
use App\Models\ActivityLog;
use App\Watchdog\ClaudeReasoner;
use App\Watchdog\Data\ReasoningInput;
use App\Watchdog\Exceptions\ClaudeConfigurationError;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->travelTo(scanDate());

    $this->input = new ReasoningInput(
        type: SignalType::LateRent,
        facts: ['days_late' => 3, 'payment_history' => ['paid_late' => 0]],
        context: ['property' => '14 Upland Road, Kelburn, Wellington', 'owner_name' => 'Ann Owner'],
        today: scanDate(),
    );
});

function reason(ReasoningInput $input)
{
    return app(ClaudeReasoner::class)->reason($input);
}

it('returns a validated proposal from a structured response', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal()))]);

    $result = reason($this->input);

    expect($result->succeeded())->toBeTrue()
        ->and($result->proposal->priority)->toBe(Priority::Low)
        ->and($result->proposal->actions)->toHaveCount(1)
        ->and($result->proposal->actions[0]->actionType)->toBe(ActionType::TextTenant)
        ->and($result->proposal->actions[0]->draftMessage)->toContain('friendly reminder');
});

it('accepts two actions for two different people, main action first', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal([
        'priority' => 'high',
        'actions' => [draftAction('text_tenant', 'Hi Sam...'), draftAction('email_owner', 'Subject: Arrears...')],
    ])))]);

    $actions = reason($this->input)->proposal->actions;

    expect($actions)->toHaveCount(2)
        ->and($actions[0]->actionType)->toBe(ActionType::TextTenant)
        ->and($actions[1]->actionType)->toBe(ActionType::EmailOwner);
});

it('rejects an invalid list of actions', function (array $actions, string $error) {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal(['actions' => $actions])))]);

    $result = reason($this->input);

    expect($result->succeeded())->toBeFalse()
        ->and($result->errors[0])->toContain($error);
})->with([
    'no actions' => [[], 'actions field is required'],
    'more than two' => [[draftAction('text_tenant'), draftAction('email_owner'), draftAction('create_task')], 'must not have more than 2 items'],
    'same type twice' => [[draftAction('text_tenant'), draftAction('text_tenant')], 'duplicate value'],
    'no_action with another action' => [[draftAction('no_action', null), draftAction('create_task')], 'no_action cannot be combined'],
]);

it('sends the model, system prompt, facts and JSON schema to the Messages API', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal()))]);

    reason($this->input);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.anthropic.com/v1/messages'
        && $request->hasHeader('x-api-key', 'test-key')
        && $request->hasHeader('anthropic-version', '2023-06-01')
        && $request['model'] === 'claude-sonnet-5-5'
        && $request['output_config']['effort'] === 'medium'
        && $request['output_config']['format']['type'] === 'json_schema'
        && $request['output_config']['format']['schema']['required'] === ['priority', 'summary', 'reasoning', 'actions']
        && str_contains($request['system'], 'New Zealand residential property manager')
        && str_contains($request['messages'][0]['content'], "Today's date (New Zealand): 2026-06-15")
        && str_contains($request['messages'][0]['content'], '"days_late": 3'));
});

it('retries once when the first response is not valid JSON', function () {
    Http::fake(['api.anthropic.com/*' => Http::sequence()
        ->push(claudeBody('Sorry, here is my answer: priority high'))
        ->push(claudeBody(validProposal()))]);

    expect(reason($this->input)->succeeded())->toBeTrue();
    Http::assertSentCount(2);
});

it('gives up after two failed attempts and reports why', function () {
    Http::fake(['api.anthropic.com/*' => Http::sequence()
        ->push(claudeBody(validProposal(['priority' => 'urgent'])))
        ->push(claudeError('api_error', 'Internal server error'), 500)]);

    $result = reason($this->input);

    expect($result->succeeded())->toBeFalse()
        ->and($result->errors)->toHaveCount(2)
        ->and($result->errors[0])->toContain('priority')
        ->and($result->errors[1])->toContain('500');
    Http::assertSentCount(2);
});

it('rejects a refused or cut-off response', function (string $stopReason) {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal(), $stopReason))]);

    $result = reason($this->input);

    expect($result->succeeded())->toBeFalse()
        ->and($result->errors[0])->toContain("Unexpected stop reason: {$stopReason}");
})->with(['refusal', 'max_tokens']);

it('requires a draft message unless the action is no_action', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal([
        'actions' => [draftAction('text_tenant', null)],
    ])))]);

    expect(reason($this->input)->errors[0])->toContain('actions.0.draft_message field is required');
});

it('accepts no_action without a draft message', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal([
        'actions' => [draftAction('no_action', null)],
    ])))]);

    expect(reason($this->input)->proposal->actions[0]->actionType)->toBe(ActionType::NoAction);
});

it('treats a timeout as a per-signal failure', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

    $result = reason($this->input);

    expect($result->succeeded())->toBeFalse()
        ->and($result->errors[0])->toContain('Could not reach the Claude API');
});

it('stops immediately on an invalid key or unknown model, without retrying', function (int $status, string $type, string $hint) {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeError($type, 'rejected'), $status)]);

    expect(fn () => reason($this->input))->toThrow(ClaudeConfigurationError::class, $hint);
    Http::assertSentCount(1);
})->with([
    'invalid key' => [401, 'authentication_error', 'Check ANTHROPIC_API_KEY'],
    'unknown model' => [404, 'not_found_error', 'Check ANTHROPIC_MODEL: "claude-sonnet-5-5"'],
]);

it('fails fast when no API key is configured', function () {
    config(['services.anthropic.key' => null]);
    Http::fake();

    expect(fn () => reason($this->input))->toThrow(ClaudeConfigurationError::class, 'ANTHROPIC_API_KEY is not set');
    Http::assertNothingSent();
});

it('logs every call with tokens, latency and outcome, but never the API key', function () {
    Http::fake(['api.anthropic.com/*' => Http::sequence()
        ->push(claudeBody('not json'))
        ->push(claudeBody(validProposal()))]);

    reason($this->input);

    $logs = ActivityLog::where('event', 'ai_call')->orderBy('id')->get();

    expect($logs)->toHaveCount(2)
        ->and($logs[0]->context['outcome'])->toBe('invalid_output')
        ->and($logs[0]->description)->toBe('Attempt 1 failed (invalid_output): Response was not valid JSON.')
        ->and($logs[1]->description)->toBe(validProposal()['summary'])
        ->and($logs[1]->context)->toMatchArray([
            'outcome' => 'ok',
            'attempt' => 2,
            'model' => 'claude-sonnet-5-5',
            'input_tokens' => 1200,
            'output_tokens' => 350,
            'stop_reason' => 'end_turn',
        ])
        ->and($logs[1]->context['latency_ms'])->toBeInt()
        ->and($logs[1]->context['prompt_version'])->toHaveLength(8)
        ->and($logs[1]->context['result']['actions'][0]['action_type'])->toBe('text_tenant')
        ->and(ActivityLog::all()->toJson())->not->toContain('test-key');
});
