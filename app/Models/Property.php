<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PropertyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $address
 * @property string $suburb
 * @property string $city
 * @property string $owner_name
 * @property string $owner_email
 * @property CarbonImmutable $healthy_homes_compliance_due
 * @property CarbonImmutable|null $last_inspection_date
 * @property CarbonImmutable $next_inspection_due
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'address', 'suburb', 'city', 'owner_name', 'owner_email',
    'healthy_homes_compliance_due', 'last_inspection_date', 'next_inspection_due',
])]
class Property extends Model
{
    /** @use HasFactory<PropertyFactory> */
    use HasFactory;

    /**
     * @return HasMany<Tenant, $this>
     */
    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }

    /**
     * @return HasMany<MaintenanceJob, $this>
     */
    public function maintenanceJobs(): HasMany
    {
        return $this->hasMany(MaintenanceJob::class);
    }

    /**
     * @return HasMany<Signal, $this>
     */
    public function signals(): HasMany
    {
        return $this->hasMany(Signal::class);
    }

    /**
     * The tenant living there today: the most recent lease that has started.
     *
     * A lease_end in the past doesn't make the property vacant: in NZ a fixed-term
     * tenancy usually rolls over to a periodic one. Uses the loaded "tenants" relation,
     * so eager load it when calling this in a loop.
     */
    public function currentTenant(CarbonImmutable $today): ?Tenant
    {
        return $this->tenants
            ->filter(fn (Tenant $tenant) => $tenant->lease_start->lte($today))
            ->sortByDesc(fn (Tenant $tenant) => $tenant->lease_start->toDateString())
            ->first();
    }

    /**
     * "12 Kelburn Parade, Kelburn, Wellington"
     */
    public function fullAddress(): string
    {
        return "{$this->address}, {$this->suburb}, {$this->city}";
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'healthy_homes_compliance_due' => 'date',
            'last_inspection_date' => 'date',
            'next_inspection_due' => 'date',
        ];
    }
}
