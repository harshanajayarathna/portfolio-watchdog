<?php

namespace App\Models;

use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Enums\Priority;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The AI's suggested response to a signal, waiting for a human decision.
 *
 * @property int $id
 * @property int $signal_id
 * @property Priority $priority
 * @property string $summary
 * @property string $reasoning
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
    'signal_id', 'priority', 'summary', 'reasoning', 'action_type', 'draft_message',
    'final_message', 'requires_approval', 'status', 'decided_by', 'decided_at',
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

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'priority' => Priority::class,
            'action_type' => ActionType::class,
            'status' => ActionStatus::class,
            'requires_approval' => 'boolean',
            'decided_at' => 'datetime',
        ];
    }
}
