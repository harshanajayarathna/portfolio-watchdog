<?php

use App\Enums\ActionStatus;
use App\Enums\SignalStatus;
use App\Models\ActivityLog;
use App\Models\User;

beforeEach(function () {
    $this->travelTo(scanDate());
    $this->user = User::factory()->create(['name' => 'Pat Manager']);
    $this->actingAs($this->user);
});

it('approves an action and records the simulated send', function () {
    $action = assessedIssue()->proposedActions->first();

    $this->post(route('actions.approve', $action))
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Text sent to Sam (simulated)']);

    $action->refresh();
    expect($action->status)->toBe(ActionStatus::Approved)
        ->and($action->final_message)->toBe($action->draft_message)
        ->and($action->decided_by)->toBe($this->user->id)
        ->and($action->decided_at)->not->toBeNull();

    $log = ActivityLog::where('event', 'action_approved')->sole();
    expect($log->user_id)->toBe($this->user->id)
        ->and($log->signal_id)->toBe($action->signal_id)
        ->and($log->context)->toMatchArray([
            'action_type' => 'text_tenant',
            'recipient' => 'Sam Taylor',
            'message' => $action->draft_message,
            'simulated' => true,
        ]);
});

it('names the owner when an email is approved', function () {
    $issue = assessedIssue(actions: [['action_type' => 'email_owner', 'draft_message' => 'Subject: Rent']]);
    $issue->property->update(['owner_name' => 'Humberto Ruiz']);

    $this->post(route('actions.approve', $issue->proposedActions->first()))
        ->assertInertiaFlash('toast.message', 'Email sent to Humberto (simulated)');
});

it('approves an edited message, keeping the AI draft for the audit trail', function () {
    $action = assessedIssue()->proposedActions->first();

    $this->post(route('actions.approve', $action), ['message' => 'Hi Sam, rent is due. Thanks!'])
        ->assertInertiaFlash('toast.type', 'success');

    $action->refresh();
    expect($action->status)->toBe(ActionStatus::Edited)
        ->and($action->final_message)->toBe('Hi Sam, rent is due. Thanks!')
        ->and($action->draft_message)->toContain('friendly reminder');

    expect(ActivityLog::where('event', 'action_edited_and_approved')->sole()->context)->toMatchArray([
        'message' => 'Hi Sam, rent is due. Thanks!',
        'original_draft' => $action->draft_message,
    ]);
});

it('treats an unchanged "edit" as a plain approval', function () {
    $action = assessedIssue()->proposedActions->first();

    $this->post(route('actions.approve', $action), ['message' => $action->draft_message]);

    expect($action->refresh()->status)->toBe(ActionStatus::Approved);
});

it('rejects an empty edited message', function () {
    $action = assessedIssue()->proposedActions->first();

    $this->post(route('actions.approve', $action), ['message' => ''])
        ->assertSessionHasErrors('message');

    expect($action->refresh()->status)->toBe(ActionStatus::Pending);
});

it('dismisses an action', function () {
    $action = assessedIssue()->proposedActions->first();

    $this->post(route('actions.dismiss', $action))
        ->assertInertiaFlash('toast', ['type' => 'info', 'message' => 'Text tenant dismissed.']);

    expect($action->refresh()->status)->toBe(ActionStatus::Dismissed)
        ->and(ActivityLog::where('event', 'action_dismissed')->sole()->user_id)->toBe($this->user->id);
});

it('decides each of two actions separately', function () {
    $issue = assessedIssue('high', [['action_type' => 'text_tenant'], ['action_type' => 'email_owner']]);
    [$text, $email] = $issue->proposedActions->all();

    $this->post(route('actions.approve', $text));

    expect($text->refresh()->status)->toBe(ActionStatus::Approved)
        ->and($email->refresh()->status)->toBe(ActionStatus::Pending)
        ->and($issue->fresh()->isResolved())->toBeFalse();

    $this->post(route('actions.dismiss', $email));

    expect($issue->fresh()->isResolved())->toBeTrue();
});

it('cannot decide the same action twice', function () {
    $action = assessedIssue()->proposedActions->first();
    $this->post(route('actions.dismiss', $action));

    $this->post(route('actions.approve', $action))
        ->assertInertiaFlash('toast', ['type' => 'warning', 'message' => 'This action has already been decided.']);

    expect($action->refresh()->status)->toBe(ActionStatus::Dismissed)
        ->and(ActivityLog::where('event', 'action_approved')->exists())->toBeFalse();
});

it('marks an issue the AI could not assess as reviewed', function () {
    $issue = assessedIssue(actions: [], attributes: ['status' => SignalStatus::NeedsReview]);

    $this->post(route('issues.reviewed', $issue))
        ->assertInertiaFlash('toast.message', 'Marked as reviewed.');

    expect($issue->refresh()->status)->toBe(SignalStatus::Reviewed)
        ->and(ActivityLog::where('event', 'signal_reviewed')->exists())->toBeTrue();
});

it('only lets "needs review" issues be marked as reviewed', function () {
    $issue = assessedIssue();

    $this->post(route('issues.reviewed', $issue))->assertStatus(409);
});

it('requires login for every decision', function () {
    auth()->logout();
    $action = assessedIssue()->proposedActions->first();

    $this->post(route('actions.approve', $action))->assertRedirect(route('login'));
    $this->post(route('actions.dismiss', $action))->assertRedirect(route('login'));

    expect($action->refresh()->status)->toBe(ActionStatus::Pending);
});
