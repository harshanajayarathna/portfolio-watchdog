<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One run of the evaluation scenarios against the real model.
 *
 * @property int $id
 * @property string $model
 * @property string $prompt_version
 * @property int $repeat
 * @property string|null $only
 * @property int $scenarios_total
 * @property int $scenarios_passed
 * @property int $input_tokens
 * @property int $output_tokens
 * @property string $cost_estimate
 * @property int $duration_ms
 * @property list<array<string, mixed>> $results
 * @property int|null $user_id
 * @property CarbonImmutable $created_at Always set: runs are only ever created.
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $user
 */
#[Fillable([
    'model', 'prompt_version', 'repeat', 'only', 'scenarios_total', 'scenarios_passed',
    'input_tokens', 'output_tokens', 'cost_estimate', 'duration_ms', 'results', 'user_id',
])]
class EvalRun extends Model
{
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
            'results' => 'array',
            'cost_estimate' => 'decimal:4',
        ];
    }
}
