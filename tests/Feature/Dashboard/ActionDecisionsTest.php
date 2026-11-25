<?php

use App\Enums\ActionStatus;
use App\Enums\SignalStatus;
use App\Models\ActivityLog;
use App\Models\User;
use App\Watchdog\DraftMessage;

beforeEach(function () {
    $this->travelTo(scanDate());
    $this->user = User::factory()->create(['name' => 'Pat Manager']);
    $this->actingAs($this->user);
});

it('approves an action, signed by the approver, and records the simulated send', function () {
    $action = assessedIssue()->proposedActions->first();
    $signed = 'Hi Sam, a friendly reminder about your rent. Pat Manager';

    $this->post(route('actions.approve', $action))
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Text sent to Sam (simulated)']);

    $action->refresh();
    expect($action->status)->toBe(ActionStatus::Approved)
        ->and($action->final_message)->toBe($signed)
        ->and($action->draft_message)->toEndWith('[Property Manager]') // the AI's draft is kept as-is
        ->and($action->decided_by)->toBe($this->user->id)
        ->and($action->decided_at)->not->toBeNull();

    $log = ActivityLog::where('event', 'action_approved')->sole();
    expect($log->user_id)->toBe($this->user->id)
        ->and($log->signal_id)->toBe($action->signal_id)
        ->and($log->context)->toMatchArray([
            'action_type' => 'text_tenant',
            'recipient' => 'Sam Taylor',
            'message' => $signed,
            'simulated' => true,
        ]);
});

it('blocks sending while the message still has a placeholder', function () {
    $action = assessedIssue(actions: [[
        'action_type' => 'book_inspection',
        'draft_message' => 'Hi Sam, we would like to inspect on [date/time]. [Property Manager]',
    ]])->proposedActions->first();

    $this->post(route('actions.approve', $action))
        ->assertSessionHasErrors(['message' => 'Replace [date/time] before sending.']);

    expect($action->refresh()->status)->toBe(ActionStatus::Pending)
        ->and(ActivityLog::where('event', 'like', 'action_%')->exists())->toBeFalse();
});

it('blocks an edited message that still has a placeholder', function () {
    $action = assessedIssue()->proposedActions->first();

    $this->post(route('actions.approve', $action), ['message' => 'Hi Sam, see you on [date]. Pat'])
        ->assertSessionHasErrors(['message' => 'Replace [date] before sending.']);

    expect($action->refresh()->status)->toBe(ActionStatus::Pending);
});

it('sends once the placeholder has been filled in', function () {
    $action = assessedIssue(actions: [[
        'action_type' => 'book_inspection',
        'draft_message' => 'Hi Sam, we would like to inspect on [date/time]. [Property Manager]',
    ]])->proposedActions->first();

    $this->post(route('actions.approve', $action), ['message' => 'Hi Sam, we would like to inspect on Friday 4 Dec at 10am. Pat Manager'])
        ->assertInertiaFlash('toast.message', 'Inspection notice sent to Sam (simulated)');

    expect($action->refresh()->status)->toBe(ActionStatus::Edited)
        ->and($action->final_message)->toContain('Friday 4 Dec at 10am');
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

    // The edit box starts with the draft as the user sees it: already signed with their name.
    $this->post(route('actions.approve', $action), ['message' => DraftMessage::signedBy($action->draft_message, $this->user)]);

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
