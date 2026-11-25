<?php

use App\Enums\SignalType;
use App\Models\Property;
use App\Models\Tenant;
use App\Watchdog\Checks\InspectionDueCheck;

beforeEach(function () {
    $this->travelTo(scanDate());
});

it('flags an overdue inspection', function () {
    $property = Property::factory()->create([
        'last_inspection_date' => scanDate()->subDays(112),
        'next_inspection_due' => scanDate()->subDays(21),
    ]);

    $signals = (new InspectionDueCheck)->run(scanDate());

    expect($signals)->toHaveCount(1);

    $signal = $signals->first();
    expect($signal->type)->toBe(SignalType::InspectionDue)
        ->and($signal->propertyId)->toBe($property->id)
        ->and($signal->fingerprint)->toBe("inspection_due:property:{$property->id}:due:2026-05-25:overdue")
        ->and($signal->facts)->toMatchArray([
            'status' => 'overdue',
            'days_overdue' => 21,
            'next_inspection_due' => '2026-05-25',
            'days_since_last_inspection' => 112,
        ]);
});

it('flags an inspection due within 14 days', function () {
    Property::factory()->create(['next_inspection_due' => scanDate()->addDays(10)]);

    $facts = (new InspectionDueCheck)->run(scanDate())->first()->facts;

    expect($facts['status'])->toBe('due_soon')
        ->and($facts['days_until_due'])->toBe(10);
});

it('raises a new fingerprint when a due-soon inspection becomes overdue', function () {
    Property::factory()->create(['next_inspection_due' => scanDate()->addDays(5)]);
    $check = new InspectionDueCheck;

    $before = $check->run(scanDate())->first()->fingerprint;
    $after = $check->run(scanDate()->addDays(6))->first()->fingerprint;

    expect($before)->toEndWith(':due_soon')
        ->and($after)->toEndWith(':overdue');
});

it('includes the current tenant so the notice can be personalised', function () {
    $property = Property::factory()->create(['next_inspection_due' => scanDate()->subDays(3)]);
    Tenant::factory()->for($property)->create(['name' => 'Old Tenant', 'lease_start' => scanDate()->subYears(3)]);
    $current = Tenant::factory()->for($property)->create(['name' => 'Mere Walker', 'lease_start' => scanDate()->subMonths(4)]);

    $signal = (new InspectionDueCheck)->run(scanDate())->first();

    expect($signal->tenantId)->toBe($current->id)
        ->and($signal->facts['occupied'])->toBeTrue()
        ->and($signal->facts['tenant_first_name'])->toBe('Mere');
});

it('treats a tenant past their fixed term as still current (periodic tenancy)', function () {
    $property = Property::factory()->create(['next_inspection_due' => scanDate()->subDays(3)]);
    Tenant::factory()->for($property)->create([
        'name' => 'Tama Rewi',
        'lease_start' => scanDate()->subMonths(14),
        'lease_end' => scanDate()->subMonths(2),
    ]);

    expect((new InspectionDueCheck)->run(scanDate())->first()->facts['tenant_first_name'])->toBe('Tama');
});

it('states that a vacant property is not occupied', function () {
    Property::factory()->create(['next_inspection_due' => scanDate()->subDays(3)]);

    $signal = (new InspectionDueCheck)->run(scanDate())->first();

    expect($signal->tenantId)->toBeNull()
        ->and($signal->facts['occupied'])->toBeFalse()
        ->and($signal->facts['tenant_first_name'])->toBeNull();
});

// Near misses ----------------------------------------------------------------

it('does not flag an inspection due in 25 days', function () {
    Property::factory()->create(['next_inspection_due' => scanDate()->addDays(25)]);

    expect((new InspectionDueCheck)->run(scanDate()))->toBeEmpty();
});
