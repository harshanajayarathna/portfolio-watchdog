<?php

namespace App\Watchdog\Data;

use App\Enums\ActionType;

/**
 * One action the AI proposes, with its ready-to-send message.
 */
final readonly class DraftAction
{
    public function __construct(
        public ActionType $actionType,
        public ?string $draftMessage,
    ) {}

    /**
     * @return array{action_type: string, draft_message: string|null}
     */
    public function toArray(): array
    {
        return [
            'action_type' => $this->actionType->value,
            'draft_message' => $this->draftMessage,
        ];
    }
}
