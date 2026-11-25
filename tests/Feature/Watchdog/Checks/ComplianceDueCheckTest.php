<?php

use App\Enums\SignalType;
use App\Models\Property;
use App\Models\Tenant;
use App\Watchdog\Checks\ComplianceDueCheck;

beforeEach(function () {
    $this->travelTo(scanDate());
});

it('flags Healthy Homes compliance due within 30 days', function () {
    $property = Property::factory()->create(['healthy_homes_compliance_due' => scanDate()->addDays(12)]);

    $signals = (new ComplianceDueCheck)->run(scanDate());

    expect($signals)->toHaveCount(1);

    $signal = $signals->first();
    expect($signal->type)->toBe(SignalType::ComplianceDue)
        ->and($signal->propertyId)->toBe($property->id)
        ->and($signal->fingerprint)->toBe("compliance_due:property:{$property->id}:due:2026-06-27:due_soon")
        ->and($signal->facts)->toMatchArray([
            'compliance_due' => '2026-06-27',
            'status' => 'due_soon',
            'days_until_due' => 12,
        ]);
});

it('flags overdue Healthy Homes compliance', function () {
    Property::factory()->create(['healthy_homes_compliance_due' => scanDate()->subDays(3)]);

    $facts = (new ComplianceDueCheck)->run(scanDate())->first()->facts;

    expect($facts['status'])->toBe('overdue')
        ->and($facts['days_overdue'])->toBe(3);
});

it('includes the current tenant so access can be arranged', function () {
    $tenant = Tenant::factory()->create(['name' => 'Hemi Parata']);
    $tenant->property->update(['healthy_homes_compliance_due' => scanDate()->addDays(12)]);

    $signal = (new ComplianceDueCheck)->run(scanDate())->first();

    expect($signal->tenantId)->toBe($tenant->id)
        ->and($signal->facts['occupied'])->toBeTrue()
        ->and($signal->facts['tenant_first_name'])->toBe('Hemi');
});

it('states that a vacant property is not occupied', function () {
    Property::factory()->create(['healthy_homes_compliance_due' => scanDate()->addDays(12)]);

    $facts = (new ComplianceDueCheck)->run(scanDate())->first()->facts;

    expect($facts['occupied'])->toBeFalse()
        ->and($facts['tenant_first_name'])->toBeNull();
});

// Near misses ----------------------------------------------------------------

it('does not flag compliance due in 60 days', function () {
    Property::factory()->create(['healthy_homes_compliance_due' => scanDate()->addDays(60)]);

    expect((new ComplianceDueCheck)->run(scanDate()))->toBeEmpty();
});
