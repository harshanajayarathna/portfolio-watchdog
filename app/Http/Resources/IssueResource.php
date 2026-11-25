<?php

namespace App\Http\Resources;

use App\Models\ProposedAction;
use App\Models\Signal;
use App\Watchdog\DraftMessage;
use App\Watchdog\PortfolioClock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One issue card on the dashboard: the rule check's facts, the AI's judgement,
 * and the 1-2 proposed actions.
 *
 * @mixin Signal
 */
class IssueResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'status' => $this->status->value,
            'is_resolved' => $this->isResolved(),
            'priority' => $this->priority?->value,
            'summary' => $this->summary,
            'reasoning' => $this->reasoning,
            'facts' => $this->facts,
            'detected_at' => PortfolioClock::local($this->detected_at)->toIso8601String(),
            'detected_ago' => $this->detected_at->diffForHumans(),
            'property' => [
                'address' => $this->property->address,
                'suburb' => $this->property->suburb,
                'city' => $this->property->city,
                'owner_name' => $this->property->owner_name,
            ],
            'tenant_name' => $this->tenant?->name,
            'actions' => $this->proposedActions->map(fn (ProposedAction $action) => $this->action($action, $request))->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function action(ProposedAction $action, Request $request): array
    {
        // Signed with the viewer's name: they are the one who would send it.
        $user = $request->user();
        $draft = $action->draft_message !== null && $user !== null
            ? DraftMessage::signedBy($action->draft_message, $user)
            : $action->draft_message;

        return [
            'id' => $action->id,
            'position' => $action->position,
            'type' => $action->action_type->value,
            'type_label' => $action->action_type->label(),
            'recipient' => $action->recipientName(),
            'draft_message' => $draft,
            // Still to be filled in by a human, e.g. ['[date/time]'].
            'placeholders' => $draft === null ? [] : DraftMessage::placeholders($draft),
            'final_message' => $action->final_message,
            'requires_approval' => $action->requires_approval,
            'status' => $action->status->value,
            'decided_by' => $action->decider?->name,
            'decided_ago' => $action->decided_at?->diffForHumans(),
        ];
    }
}
