<?php

use App\Enums\SignalType;
use App\Models\Tenant;
use App\Watchdog\Checks\LeaseExpiryCheck;

beforeEach(function () {
    $this->travelTo(scanDate());
});

it('flags a lease ending within 30 days with no renewal offered', function () {
    $tenant = Tenant::factory()->create([
        'lease_start' => scanDate()->addDays(18)->subYear(),
        'lease_end' => scanDate()->addDays(18),
        'weekly_rent' => 650,
    ]);

    $signals = (new LeaseExpiryCheck)->run(scanDate());

    expect($signals)->toHaveCount(1);

    $signal = $signals->first();
    expect($signal->type)->toBe(SignalType::LeaseExpiry)
        ->and($signal->tenantId)->toBe($tenant->id)
        ->and($signal->fingerprint)->toBe("lease_expiry:tenant:{$tenant->id}:ends:2026-07-03")
        ->and($signal->facts)->toMatchArray([
            'lease_end' => '2026-07-03',
            'days_until_lease_end' => 18,
            'tenancy_length_months' => 11,
            'renewal_offered' => false,
        ]);
});

// Near misses ----------------------------------------------------------------

it('does not flag a lease when a renewal has already been offered', function () {
    Tenant::factory()->create([
        'lease_end' => scanDate()->addDays(22),
        'renewal_offered_at' => scanDate()->subDays(10),
    ]);

    expect((new LeaseExpiryCheck)->run(scanDate()))->toBeEmpty();
});

it('does not flag a lease ending in 60 days', function () {
    Tenant::factory()->create(['lease_end' => scanDate()->addDays(60)]);

    expect((new LeaseExpiryCheck)->run(scanDate()))->toBeEmpty();
});

it('does not flag a lease that has already ended', function () {
    Tenant::factory()->create(['lease_end' => scanDate()->subDays(5)]);

    expect((new LeaseExpiryCheck)->run(scanDate()))->toBeEmpty();
});
