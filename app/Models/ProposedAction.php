<?php

namespace App\Models;

use App\Enums\ActionStatus;
use App\Enums\ActionType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One action the AI suggests for a signal, waiting for a human decision.
 * The judgement behind it (priority, summary, reasoning) is on the signal.
 *
 * @property int $id
 * @property int $signal_id
 * @property int $position
 * @property ActionType $action_type
 * @property string|null $draft_message
 * @property string|null $final_message
 * @property bool $requires_approval
 * @property ActionStatus $status
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Signal $signal
 * @property-read User|null $decider
 */
#[Fillable([
    'signal_id', 'position', 'action_type', 'draft_message', 'final_message',
    'requires_approval', 'status', 'decided_by', 'decided_at',
])]
class ProposedAction extends Model
{
    /**
     * @return BelongsTo<Signal, $this>
     */
    public function signal(): BelongsTo
    {
        return $this->belongsTo(Signal::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isPending(): bool
    {
        return $this->status === ActionStatus::Pending;
    }

    /**
     * Who the message goes to: the tenant for texts and inspection notices, the owner for
     * emails. Null for internal actions (tasks, no action).
     */
    public function recipientName(): ?string
    {
        return match ($this->action_type) {
            ActionType::TextTenant, ActionType::BookInspection => $this->signal->tenant->name ?? 'the tenant',
            ActionType::EmailOwner => $this->signal->property->owner_name,
            ActionType::CreateTask, ActionType::NoAction => null,
        };
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action_type' => ActionType::class,
            'status' => ActionStatus::class,
            'requires_approval' => 'boolean',
            'decided_at' => 'datetime',
        ];
    }
}
