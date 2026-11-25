<?php

use App\Models\RentPayment;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Pest-style tests in tests/Feature get the Laravel TestCase and a fresh
| in-memory SQLite database for every test.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * A fixed "today" so date-based tests never depend on when they run.
 */
function scanDate(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-06-15');
}

/**
 * Creates weekly rent payments, newest first.
 * Each entry in $daysLate is how late that week was paid, or null if still unpaid.
 *
 * Example: weeklyRent($tenant, scanDate()->subDays(3), [null, 0, 0]) means this week's
 * rent (due 3 days ago) is unpaid and the two weeks before were paid on time.
 *
 * @param  array<int, int|null>  $daysLate
 */
function weeklyRent(Tenant $tenant, CarbonImmutable $latestDueDate, array $daysLate): void
{
    foreach ($daysLate as $weeksAgo => $late) {
        $dueDate = $latestDueDate->subWeeks($weeksAgo);

        RentPayment::factory()->for($tenant)->create([
            'due_date' => $dueDate,
            'amount_due' => $tenant->weekly_rent,
            'paid_date' => $late === null ? null : $dueDate->addDays($late),
            'amount_paid' => $late === null ? 0 : $tenant->weekly_rent,
        ]);
    }
}
