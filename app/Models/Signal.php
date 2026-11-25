<?php

namespace App\Models;

use App\Enums\Priority;
use App\Enums\SignalStatus;
use App\Enums\SignalType;
use Carbon\CarbonImmutable;
use Database\Factories\SignalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A problem found by a rule check (facts), plus the AI's judgement of it once reasoned
 * (priority, summary, reasoning). The actions it proposes are separate rows.
 *
 * @property int $id
 * @property SignalType $type
 * @property int $property_id
 * @property int|null $tenant_id
 * @property array<string, mixed> $facts
 * @property string $fingerprint
 * @property SignalStatus $status
 * @property Priority|null $priority
 * @property string|null $summary
 * @property string|null $reasoning
 * @property CarbonImmutable $detected_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 * @property-read Tenant|null $tenant
 * @property-read Collection<int, ProposedAction> $proposedActions
 */
#[Fillable([
    'type', 'property_id', 'tenant_id', 'facts', 'fingerprint', 'status',
    'priority', 'summary', 'reasoning', 'detected_at',
])]
class Signal extends Model
{
    /** @use HasFactory<SignalFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * One or two actions, main action first.
     *
     * @return HasMany<ProposedAction, $this>
     */
    public function proposedActions(): HasMany
    {
        return $this->hasMany(ProposedAction::class)->orderBy('position');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => SignalType::class,
            'status' => SignalStatus::class,
            'priority' => Priority::class,
            'facts' => 'array',
            'detected_at' => 'datetime',
        ];
    }
}
