<?php

use App\Enums\SignalType;
use App\Models\Tenant;
use App\Watchdog\Checks\LateRentCheck;

beforeEach(function () {
    $this->travelTo(scanDate());
    $this->tenant = Tenant::factory()->create(['name' => 'Sam Taylor', 'weekly_rent' => 650]);
});

it('flags rent that is 3 days overdue', function () {
    weeklyRent($this->tenant, scanDate()->subDays(3), [null, 0, 0, 0]);

    $signals = (new LateRentCheck)->run(scanDate());

    expect($signals)->toHaveCount(1);

    $signal = $signals->first();
    expect($signal->type)->toBe(SignalType::LateRent)
        ->and($signal->tenantId)->toBe($this->tenant->id)
        ->and($signal->propertyId)->toBe($this->tenant->property_id)
        ->and($signal->fingerprint)->toBe("late_rent:tenant:{$this->tenant->id}:due:2026-06-12")
        ->and($signal->facts['tenant_first_name'])->toBe('Sam')
        ->and($signal->facts['days_late'])->toBe(3)
        ->and($signal->facts['unpaid_payments'])->toBe(1)
        ->and($signal->facts['amount_overdue'])->toEqual(650);
});

it('includes the tenant payment history in the facts', function () {
    weeklyRent($this->tenant, scanDate()->subDays(3), [null, 0, 5, 0, 2]);

    $history = (new LateRentCheck)->run(scanDate())->first()->facts['payment_history'];

    expect($history['payments_made'])->toBe(4)
        ->and($history['paid_on_time'])->toBe(2)
        ->and($history['paid_late'])->toBe(2)
        ->and($history['max_days_late'])->toBe(5)
        ->and($history['average_days_late_when_late'])->toEqual(3.5)
        ->and($history['recent_payments'][0])->toBe([
            'due_date' => '2026-06-05',
            'paid_date' => '2026-06-05',
            'days_late' => 0,
        ]);
});

it('measures from the oldest unpaid payment when several weeks are missed', function () {
    weeklyRent($this->tenant, scanDate()->subDays(4), [null, null, 0]);

    $facts = (new LateRentCheck)->run(scanDate())->first()->facts;

    expect($facts['days_late'])->toBe(11)
        ->and($facts['oldest_unpaid_due_date'])->toBe('2026-06-04')
        ->and($facts['unpaid_payments'])->toBe(2)
        ->and($facts['amount_overdue'])->toEqual(1300);
});

// Near misses ----------------------------------------------------------------

it('does not flag rent that is only 1 or 2 days overdue', function (int $daysOverdue) {
    weeklyRent($this->tenant, scanDate()->subDays($daysOverdue), [null, 0, 0]);

    expect((new LateRentCheck)->run(scanDate()))->toBeEmpty();
})->with([1, 2]);

it('does not flag a tenant who paid 1 day late once but is now up to date', function () {
    weeklyRent($this->tenant, scanDate()->subDays(2), [0, 0, 1, 0, 0]);

    expect((new LateRentCheck)->run(scanDate()))->toBeEmpty();
});

it('does not flag a tenant who has paid everything', function () {
    weeklyRent($this->tenant, scanDate(), [0, 0, 0, 0]);

    expect((new LateRentCheck)->run(scanDate()))->toBeEmpty();
});
