<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Audit trail: every scan, AI call and human decision.
 *
 * @property int $id
 * @property string $event
 * @property string $description
 * @property array<string, mixed>|null $context
 * @property int|null $signal_id
 * @property int|null $user_id
 * @property CarbonImmutable $created_at Always set: entries are only ever created, never built by hand.
 * @property CarbonImmutable|null $updated_at
 * @property-read Signal|null $signal
 * @property-read User|null $user
 */
#[Fillable(['event', 'description', 'context', 'signal_id', 'user_id'])]
class ActivityLog extends Model
{
    protected $table = 'activity_log';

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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'context' => 'array',
        ];
    }
}
