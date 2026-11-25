<?php

use App\Enums\SignalStatus;
use App\Enums\SignalType;
use App\Models\Property;
use App\Models\Signal;
use App\Models\Tenant;
use App\Watchdog\WatchdogScanner;

beforeEach(function () {
    $this->travelTo(scanDate());

    // Two problems: an overdue inspection and a lease about to end.
    Property::factory()->create(['next_inspection_due' => scanDate()->subDays(7)]);
    Tenant::factory()->create(['lease_end' => scanDate()->addDays(20)]);
});

it('stores a signal for each problem found by the checks', function () {
    $result = app(WatchdogScanner::class)->scan(scanDate());

    expect($result->signalsFound)->toBe(2)
        ->and($result->newSignals)->toHaveCount(2)
        ->and(Signal::pluck('type')->all())->toEqualCanonicalizing([SignalType::InspectionDue, SignalType::LeaseExpiry]);

    $signal = Signal::where('type', SignalType::InspectionDue)->firstOrFail();
    expect($signal->status)->toBe(SignalStatus::New)
        ->and($signal->facts['days_overdue'])->toBe(7);
});

it('does not store duplicate signals when the scan runs twice', function () {
    $scanner = app(WatchdogScanner::class);

    $scanner->scan(scanDate());
    $second = $scanner->scan(scanDate());

    expect(Signal::count())->toBe(2)
        ->and($second->signalsFound)->toBe(2)
        ->and($second->newSignals)->toBeEmpty()
        ->and($second->duplicatesSkipped())->toBe(2);
});
