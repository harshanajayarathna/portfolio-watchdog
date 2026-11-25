<?php

namespace App\Watchdog;

use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Enums\SignalStatus;
use App\Models\ProposedAction;
use App\Models\Signal;
use App\Models\User;
use App\Watchdog\Exceptions\ActionAlreadyDecided;
use App\Watchdog\Exceptions\MessageHasPlaceholders;
use Illuminate\Support\Str;

/**
 * Human decisions on proposed actions: approve (optionally after editing) or dismiss.
 *
 * Nothing is really sent in this demo. "Sending" means recording the final message in
 * the activity log, which is where a real email/SMS integration would plug in.
 */
class ActionDecisions
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * @return string Feedback for the person who approved, e.g. "Text sent to Octavia (simulated)".
     *
     * @throws ActionAlreadyDecided
     * @throws MessageHasPlaceholders When the message still contains e.g. "[date/time]".
     */
    public function approve(ProposedAction $action, User $user, ?string $editedMessage = null): string
    {
        // The draft as this user sees it: signed with their name.
        $signedDraft = $action->draft_message === null ? null : DraftMessage::signedBy($action->draft_message, $user);

        $wasEdited = $editedMessage !== null && trim($editedMessage) !== trim((string) $signedDraft);
        $finalMessage = $wasEdited ? trim($editedMessage) : $signedDraft;

        if ($finalMessage !== null && ($placeholders = DraftMessage::placeholders($finalMessage)) !== []) {
            throw new MessageHasPlaceholders($placeholders);
        }

        $this->decide($action, $user, [
            'status' => $wasEdited ? ActionStatus::Edited : ActionStatus::Approved,
            'final_message' => $finalMessage,
        ]);

        $feedback = $this->feedback($action);

        $this->logger->log(
            event: $wasEdited ? 'action_edited_and_approved' : 'action_approved',
            description: $user->name.($wasEdited ? ' edited and approved' : ' approved')." \"{$action->action_type->label()}\". {$feedback}.",
            context: [
                'action_id' => $action->id,
                'action_type' => $action->action_type->value,
                'recipient' => $action->recipientName(),
                'message' => $finalMessage,
                'original_draft' => $wasEdited ? $action->draft_message : null,
                'simulated' => true,
            ],
            signalId: $action->signal_id,
            userId: $user->id,
        );

        return $feedback;
    }

    /**
     * @throws ActionAlreadyDecided
     */
    public function dismiss(ProposedAction $action, User $user): void
    {
        $this->decide($action, $user, ['status' => ActionStatus::Dismissed]);

        $this->logger->log(
            event: 'action_dismissed',
            description: "{$user->name} dismissed \"{$action->action_type->label()}\".",
            context: [
                'action_id' => $action->id,
                'action_type' => $action->action_type->value,
                'draft_message' => $action->draft_message,
            ],
            signalId: $action->signal_id,
            userId: $user->id,
        );
    }

    /**
     * Closes a signal the AI couldn't assess, after a human has looked at the facts.
     */
    public function markReviewed(Signal $signal, User $user): void
    {
        $signal->update(['status' => SignalStatus::Reviewed]);

        $this->logger->log(
            event: 'signal_reviewed',
            description: "{$user->name} reviewed \"{$signal->type->label()}\" at {$signal->property->address} manually.",
            signalId: $signal->id,
            userId: $user->id,
        );
    }

    /**
     * Records the decision only if the action is still pending. Checking and updating in one
     * query means a double click (or two open tabs) can't decide the same action twice.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws ActionAlreadyDecided
     */
    private function decide(ProposedAction $action, User $user, array $changes): void
    {
        $updated = ProposedAction::query()
            ->whereKey($action->id)
            ->where('status', ActionStatus::Pending)
            ->update([...$changes, 'decided_by' => $user->id, 'decided_at' => now()]);

        if ($updated === 0) {
            throw new ActionAlreadyDecided;
        }

        $action->refresh();
    }

    private function feedback(ProposedAction $action): string
    {
        $firstName = Str::before((string) $action->recipientName(), ' ');

        return match ($action->action_type) {
            ActionType::TextTenant => "Text sent to {$firstName} (simulated)",
            ActionType::EmailOwner => "Email sent to {$firstName} (simulated)",
            ActionType::BookInspection => "Inspection notice sent to {$firstName} (simulated)",
            ActionType::CreateTask => 'Task added to the task list (simulated)',
            ActionType::NoAction => 'Marked as no action needed',
        };
    }
}
