<?php

use App\Models\Property;
use App\Models\Signal;
use App\Models\Tenant;
use App\Watchdog\PortfolioClock;
use App\Watchdog\WatchdogScanner;
use Database\Seeders\PortfolioSeeder;

beforeEach(function () {
    $this->travelTo(scanDate());
    $this->seed(PortfolioSeeder::class);
    app(WatchdogScanner::class)->scan(PortfolioClock::today());
});

it('seeds 20 properties', function () {
    expect(Property::count())->toBe(20);
});

it('uses plain first and last names, with no prefixes or suffixes', function () {
    $names = Tenant::pluck('name')->merge(Property::pluck('owner_name'));

    expect($names)->toHaveCount(40)
        ->each->toMatch("/^[A-Za-z'-]+ [A-Za-z'-]+$/");
});

it('flags exactly the six planted problems and none of the near misses', function () {
    $flagged = Signal::with('property')->get()
        ->map(fn (Signal $signal) => $signal->type->value.' @ '.$signal->property->address)
        ->all();

    expect($flagged)->toEqualCanonicalizing([
        'late_rent @ 14 Upland Road',
        'late_rent @ 27 Constable Street',
        'repeat_maintenance @ 8 Campbell Street',
        'inspection_due @ 52 The Parade',
        'lease_expiry @ 113 Miramar Avenue',
        'compliance_due @ 41 Jackson Street',
    ]);
});

it('gives the two late payers very different payment histories', function () {
    $facts = fn (string $address) => Signal::whereRelation('property', 'address', $address)->firstOrFail()->facts;

    $oversight = $facts('14 Upland Road');
    $serious = $facts('27 Constable Street');

    expect($oversight['days_late'])->toBe(3)
        ->and($oversight['payment_history']['paid_late'])->toBe(0)
        ->and($serious['days_late'])->toBe(11)
        ->and($serious['unpaid_payments'])->toBe(2)
        ->and($serious['payment_history']['paid_late'])->toBeGreaterThan(10);
});
