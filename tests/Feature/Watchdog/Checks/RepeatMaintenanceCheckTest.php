<?php

use App\Enums\MaintenanceCategory;
use App\Enums\SignalType;
use App\Models\MaintenanceJob;
use App\Models\Property;
use App\Models\Tenant;
use App\Watchdog\Checks\RepeatMaintenanceCheck;

beforeEach(function () {
    $this->travelTo(scanDate());
    $this->property = Property::factory()->create();
});

function jobAt(Property $property, MaintenanceCategory $category, int $daysAgo, int $cost = 200): MaintenanceJob
{
    return MaintenanceJob::factory()->for($property)->create([
        'category' => $category,
        'reported_at' => scanDate()->subDays($daysAgo),
        'cost' => $cost,
    ]);
}

it('flags 3 jobs of the same category within 90 days', function () {
    jobAt($this->property, MaintenanceCategory::Plumbing, 52, 185);
    jobAt($this->property, MaintenanceCategory::Plumbing, 29, 240);
    $latest = jobAt($this->property, MaintenanceCategory::Plumbing, 6, 410);

    $signals = (new RepeatMaintenanceCheck)->run(scanDate());

    expect($signals)->toHaveCount(1);

    $signal = $signals->first();
    expect($signal->type)->toBe(SignalType::RepeatMaintenance)
        ->and($signal->propertyId)->toBe($this->property->id)
        ->and($signal->tenantId)->toBeNull()
        ->and($signal->fingerprint)->toBe("repeat_maintenance:property:{$this->property->id}:plumbing:job:{$latest->id}")
        ->and($signal->facts['category'])->toBe('plumbing')
        ->and($signal->facts['job_count'])->toBe(3)
        ->and($signal->facts['total_cost'])->toEqual(835)
        ->and($signal->facts['days_between_first_and_latest'])->toBe(46)
        ->and($signal->facts['jobs'][0]['reported_at'])->toBe('2026-04-24');
});

it('includes the current tenant so access can be arranged', function () {
    $tenant = Tenant::factory()->for($this->property)->create(['name' => 'Ana Fifita']);
    jobAt($this->property, MaintenanceCategory::Plumbing, 50);
    jobAt($this->property, MaintenanceCategory::Plumbing, 20);
    jobAt($this->property, MaintenanceCategory::Plumbing, 5);

    $signal = (new RepeatMaintenanceCheck)->run(scanDate())->first();

    expect($signal->tenantId)->toBe($tenant->id)
        ->and($signal->facts['occupied'])->toBeTrue()
        ->and($signal->facts['tenant_first_name'])->toBe('Ana');
});

it('states that a vacant property is not occupied', function () {
    jobAt($this->property, MaintenanceCategory::Plumbing, 50);
    jobAt($this->property, MaintenanceCategory::Plumbing, 20);
    jobAt($this->property, MaintenanceCategory::Plumbing, 5);

    $facts = (new RepeatMaintenanceCheck)->run(scanDate())->first()->facts;

    expect($facts['occupied'])->toBeFalse()
        ->and($facts['tenant_first_name'])->toBeNull();
});

it('includes the 90th day in the window', function () {
    jobAt($this->property, MaintenanceCategory::Roofing, 90);
    jobAt($this->property, MaintenanceCategory::Roofing, 40);
    jobAt($this->property, MaintenanceCategory::Roofing, 1);

    expect((new RepeatMaintenanceCheck)->run(scanDate()))->toHaveCount(1);
});

// Near misses ----------------------------------------------------------------

it('does not flag a one-off job', function () {
    jobAt($this->property, MaintenanceCategory::Appliance, 20);

    expect((new RepeatMaintenanceCheck)->run(scanDate()))->toBeEmpty();
});

it('does not flag 3 recent jobs in different categories', function () {
    jobAt($this->property, MaintenanceCategory::Plumbing, 70);
    jobAt($this->property, MaintenanceCategory::Electrical, 40);
    jobAt($this->property, MaintenanceCategory::Plumbing, 12);

    expect((new RepeatMaintenanceCheck)->run(scanDate()))->toBeEmpty();
});

it('does not flag 3 jobs when the oldest is outside the 90-day window', function () {
    jobAt($this->property, MaintenanceCategory::Roofing, 150);
    jobAt($this->property, MaintenanceCategory::Roofing, 80);
    jobAt($this->property, MaintenanceCategory::Roofing, 30);

    expect((new RepeatMaintenanceCheck)->run(scanDate()))->toBeEmpty();
});

it('does not combine jobs from different properties', function () {
    $neighbour = Property::factory()->create();

    jobAt($this->property, MaintenanceCategory::Plumbing, 50);
    jobAt($this->property, MaintenanceCategory::Plumbing, 20);
    jobAt($neighbour, MaintenanceCategory::Plumbing, 10);

    expect((new RepeatMaintenanceCheck)->run(scanDate()))->toBeEmpty();
});
