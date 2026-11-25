<?php

namespace App\Models;

use App\Enums\MaintenanceCategory;
use Carbon\CarbonImmutable;
use Database\Factories\MaintenanceJobFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property MaintenanceCategory $category
 * @property string $description
 * @property CarbonImmutable $reported_at
 * @property string $cost
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 */
#[Fillable(['property_id', 'category', 'description', 'reported_at', 'cost'])]
class MaintenanceJob extends Model
{
    /** @use HasFactory<MaintenanceJobFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => MaintenanceCategory::class,
            'reported_at' => 'date',
            'cost' => 'decimal:2',
        ];
    }
}
