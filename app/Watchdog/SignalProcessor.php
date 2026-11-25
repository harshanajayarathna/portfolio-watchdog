<?php

namespace App\Watchdog;

use App\Enums\ActionStatus;
use App\Enums\SignalStatus;
use App\Models\ProposedAction;
use App\Models\Signal;
use App\Watchdog\Data\ReasoningInput;
use App\Watchdog\Exceptions\ClaudeConfigurationError;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns one signal into the AI's judgement plus stored proposed actions
 * (or marks it for human review).
 */
class SignalProcessor
{
    public function __construct(
        private ClaudeReasoner $reasoner,
        private ApprovalPolicy $approvalPolicy,
        private ActivityLogger $logger,
    ) {}

    /**
     * @return Collection<int, ProposedAction>|null Null when the AI failed and the signal needs human review.
     *
     * @throws ClaudeConfigurationError When the API can't be used at all. The signal stays "new".
     */
    public function process(Signal $signal): ?Collection
    {
        $result = $this->reasoner->reason(ReasoningInput::fromSignal($signal, PortfolioClock::today()));

        if ($result->proposal === null) {
            $signal->update(['status' => SignalStatus::NeedsReview]);

            $this->logger->log(
                event: 'signal_needs_review',
                description: "AI could not assess {$signal->type->value}; a human needs to review the facts.",
                context: ['errors' => $result->errors],
                signalId: $signal->id,
            );

            return null;
        }

        $proposal = $result->proposal;

        // All or nothing: never leave a signal with a judgement but only some of its actions.
        DB::transaction(function () use ($signal, $proposal) {
            $signal->update([
                'status' => SignalStatus::Reasoned,
                'priority' => $proposal->priority,
                'summary' => $proposal->summary,
                'reasoning' => $proposal->reasoning,
            ]);

            foreach ($proposal->actions as $index => $action) {
                $signal->proposedActions()->create([
                    'position' => $index + 1,
                    'action_type' => $action->actionType,
                    'draft_message' => $action->draftMessage,
                    'requires_approval' => $this->approvalPolicy->requiresApproval($signal->type, $proposal->priority, $action->actionType),
                    'status' => ActionStatus::Pending,
                ]);
            }
        });

        return $signal->proposedActions()->get();
    }
}
