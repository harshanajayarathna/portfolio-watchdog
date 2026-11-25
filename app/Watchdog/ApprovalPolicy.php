<?php

namespace App\Watchdog;

use App\Enums\ActionType;
use App\Enums\Priority;
use App\Enums\SignalType;

/**
 * Decides whether a proposed action needs a human to approve it. Checked per action,
 * so an issue with two actions can have one that needs approval and one that doesn't.
 *
 * This is deliberately plain PHP, not part of the prompt: the AI's output can't
 * switch off human review for serious matters, even if it rates them "low".
 */
class ApprovalPolicy
{
    /** Signal types with legal or financial risk: always reviewed, whatever the AI says. */
    private const ALWAYS_REVIEW = [
        SignalType::LateRent,
        SignalType::ComplianceDue,
    ];

    /** Actions that contact someone outside the agency. */
    private const EXTERNAL_ACTIONS = [
        ActionType::EmailOwner,
        ActionType::TextTenant,
        ActionType::BookInspection,
    ];

    public function requiresApproval(SignalType $type, Priority $priority, ActionType $actionType): bool
    {
        return $priority === Priority::High
            || in_array($type, self::ALWAYS_REVIEW, true)
            || in_array($actionType, self::EXTERNAL_ACTIONS, true);
    }
}
