<?php

use App\Enums\SignalType;
use App\Models\Tenant;
use App\Watchdog\Checks\LeaseExpiryCheck;

beforeEach(function () {
    $this->travelTo(scanDate());
});

it('flags a lease ending within 90 days with no renewal offered', function () {
    $tenant = Tenant::factory()->create([
        'name' => 'Aroha Ngata',
        'lease_start' => scanDate()->addDays(55)->subYear(),
        'lease_end' => scanDate()->addDays(55),
        'weekly_rent' => 650,
    ]);

    $signals = (new LeaseExpiryCheck)->run(scanDate());

    expect($signals)->toHaveCount(1);

    $signal = $signals->first();
    expect($signal->type)->toBe(SignalType::LeaseExpiry)
        ->and($signal->tenantId)->toBe($tenant->id)
        ->and($signal->fingerprint)->toBe("lease_expiry:tenant:{$tenant->id}:ends:2026-08-09")
        ->and($signal->facts)->toMatchArray([
            'tenant_first_name' => 'Aroha',
            'lease_end' => '2026-08-09',
            'days_until_lease_end' => 55,
            'tenancy_length_months' => 10,
            'renewal_offered' => false,
        ]);
});

it('calculates the notice window (90 to 21 days before the end date)', function () {
    Tenant::factory()->create(['lease_end' => scanDate()->addDays(55)]);

    $facts = (new LeaseExpiryCheck)->run(scanDate())->first()->facts;

    expect($facts)->toMatchArray([
        'notice_window_opens' => '2026-05-11',
        'notice_deadline' => '2026-07-19',
        'days_until_notice_deadline' => 34,
        'inside_notice_window' => true,
    ]);
});

it('shows when the notice deadline has passed', function () {
    Tenant::factory()->create(['lease_end' => scanDate()->addDays(10)]);

    $facts = (new LeaseExpiryCheck)->run(scanDate())->first()->facts;

    expect($facts['days_until_notice_deadline'])->toBe(-11)
        ->and($facts['inside_notice_window'])->toBeFalse();
});

it('counts the deadline day itself as inside the window', function () {
    Tenant::factory()->create(['lease_end' => scanDate()->addDays(21)]);

    $facts = (new LeaseExpiryCheck)->run(scanDate())->first()->facts;

    expect($facts['days_until_notice_deadline'])->toBe(0)
        ->and($facts['inside_notice_window'])->toBeTrue();
});

it('includes the 90th day in the window', function () {
    Tenant::factory()->create(['lease_end' => scanDate()->addDays(90)]);

    expect((new LeaseExpiryCheck)->run(scanDate()))->toHaveCount(1);
});

// Near misses ----------------------------------------------------------------

it('does not flag a lease when a renewal has already been offered', function () {
    Tenant::factory()->create([
        'lease_end' => scanDate()->addDays(45),
        'renewal_offered_at' => scanDate()->subDays(10),
    ]);

    expect((new LeaseExpiryCheck)->run(scanDate()))->toBeEmpty();
});

it('does not flag a lease ending in 91 days', function () {
    Tenant::factory()->create(['lease_end' => scanDate()->addDays(91)]);

    expect((new LeaseExpiryCheck)->run(scanDate()))->toBeEmpty();
});

it('does not flag a lease that has already ended', function () {
    Tenant::factory()->create(['lease_end' => scanDate()->subDays(5)]);

    expect((new LeaseExpiryCheck)->run(scanDate()))->toBeEmpty();
});
