<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $property_id
 * @property string $name
 * @property string $email
 * @property string $phone
 * @property CarbonImmutable $lease_start
 * @property CarbonImmutable $lease_end
 * @property CarbonImmutable|null $renewal_offered_at
 * @property string $weekly_rent
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 */
#[Fillable([
    'property_id', 'name', 'email', 'phone',
    'lease_start', 'lease_end', 'renewal_offered_at', 'weekly_rent',
])]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return HasMany<RentPayment, $this>
     */
    public function rentPayments(): HasMany
    {
        return $this->hasMany(RentPayment::class);
    }

    /**
     * "Aroha Ngata" -> "Aroha". Used to personalise messages.
     */
    public function firstName(): string
    {
        return Str::before($this->name, ' ');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lease_start' => 'date',
            'lease_end' => 'date',
            'renewal_offered_at' => 'date',
            'weekly_rent' => 'decimal:2',
        ];
    }
}
