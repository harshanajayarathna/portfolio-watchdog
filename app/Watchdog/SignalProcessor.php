<?php

namespace App\Watchdog;

use App\Enums\ActionStatus;
use App\Enums\SignalStatus;
use App\Models\ProposedAction;
use App\Models\Signal;
use App\Watchdog\Data\ReasoningInput;
use App\Watchdog\Exceptions\ClaudeConfigurationError;

/**
 * Turns one signal into a stored proposed action (or marks it for human review).
 */
class SignalProcessor
{
    public function __construct(
        private ClaudeReasoner $reasoner,
        private ApprovalPolicy $approvalPolicy,
        private ActivityLogger $logger,
    ) {}

    /**
     * @return ProposedAction|null Null when the AI failed and the signal needs human review.
     *
     * @throws ClaudeConfigurationError When the API can't be used at all. The signal stays "new".
     */
    public function process(Signal $signal): ?ProposedAction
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

        $action = $signal->proposedAction()->create([
            ...$proposal->toArray(),
            'requires_approval' => $this->approvalPolicy->requiresApproval($signal->type, $proposal),
            'status' => ActionStatus::Pending,
        ]);

        $signal->update(['status' => SignalStatus::Reasoned]);

        return $action;
    }
}
