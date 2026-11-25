<?php

namespace Database\Seeders;

use App\Enums\MaintenanceCategory;
use App\Models\MaintenanceJob;
use App\Models\Property;
use App\Models\RentPayment;
use App\Models\Tenant;
use App\Watchdog\PortfolioClock;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * A demo portfolio of 20 Wellington-region rentals.
 *
 * Six problems are planted on purpose, plus "near misses" that look similar but should
 * NOT be flagged. Every date is relative to today (NZ time), so the demo always works.
 * PortfolioSeederTest checks that the scan flags exactly the six planted problems.
 */
class PortfolioSeeder extends Seeder
{
    /**
     * [address, suburb, city, weekly rent in NZD]. Owners and tenants are fake (Faker).
     */
    private const PROPERTIES = [
        ['14 Upland Road', 'Kelburn', 'Wellington', 780],            // 0  Planted: on-time payer now 3 days late
        ['27 Constable Street', 'Newtown', 'Wellington', 620],       // 1  Planted: habitual late payer, 11 days late
        ['8 Campbell Street', 'Karori', 'Wellington', 720],          // 2  Planted: 3 plumbing jobs in 60 days
        ['52 The Parade', 'Island Bay', 'Wellington', 690],          // 3  Planted: inspection overdue
        ['113 Miramar Avenue', 'Miramar', 'Wellington', 650],        // 4  Planted: lease ends in 55 days, no renewal
        ['41 Jackson Street', 'Petone', 'Lower Hutt', 610],          // 5  Planted: Healthy Homes due in 12 days
        ['9 Moxham Avenue', 'Hataitai', 'Wellington', 700],          // 6  Near miss: paid 1 day late once
        ['23 Austin Street', 'Mount Victoria', 'Wellington', 740],   // 7  Near miss: rent due yesterday, not yet paid
        ['5 Broderick Road', 'Johnsonville', 'Wellington', 590],     // 8  Near miss: one-off oven repair
        ['66 Onslow Road', 'Khandallah', 'Wellington', 820],         // 9  Near miss: 3 recent jobs, mixed categories
        ['17 Main Road', 'Tawa', 'Wellington', 600],                 // 10 Near miss: 3 roofing jobs, oldest outside 90 days
        ['30 Te Pene Avenue', 'Titahi Bay', 'Porirua', 560],         // 11 Near miss: lease ends soon but renewal offered
        ['88 Kingsford Smith Street', 'Lyall Bay', 'Wellington', 680], // 12 Near miss: inspection due in 25 days
        ['12 Coutts Street', 'Kilbirnie', 'Wellington', 630],        // 13 Near miss: Healthy Homes due in 60 days
        ['45 Brooklyn Road', 'Brooklyn', 'Wellington', 660],         // 14 Healthy
        ['3 Aro Street', 'Aro Valley', 'Wellington', 540],           // 15 Healthy
        ['71 Waterloo Road', 'Hutt Central', 'Lower Hutt', 620],     // 16 Healthy
        ['19 Crofton Road', 'Ngaio', 'Wellington', 710],             // 17 Healthy
        ['102 Fergusson Drive', 'Trentham', 'Upper Hutt', 580],      // 18 Healthy
        ['7 Seatoun Heights Road', 'Seatoun', 'Wellington', 890],    // 19 Healthy
    ];

    /**
     * Days late for a tenant who is often late (cycled through their history).
     */
    private const HABITUAL_LATE_PATTERN = [6, 0, 4, 9, 0, 3, 0, 7, 0, 5, 2, 0, 8];

    private CarbonImmutable $today;

    public function run(): void
    {
        // One transaction: SQLite otherwise writes each of the ~500 rows to disk separately (slow on Windows).
        DB::transaction(fn () => $this->seedPortfolio());
    }

    private function seedPortfolio(): void
    {
        fake()->seed(2026);
        $this->today = PortfolioClock::today();

        /** @var array<int, Tenant> $tenants */
        $tenants = [];

        foreach (self::PROPERTIES as $index => [$address, $suburb, $city, $rent]) {
            $tenants[$index] = $this->createHealthyTenancy($index, $address, $suburb, $city, $rent);
        }

        // Planted problems: each should produce exactly one signal.
        $this->onTimePayerNowThreeDaysLate($tenants[0]);
        $this->habitualLatePayerNowElevenDaysLate($tenants[1]);
        $this->threePlumbingJobsInSixtyDays($tenants[2]->property);
        $this->inspectionOverdue($tenants[3]->property);
        $this->leaseEndingWithNoRenewal($tenants[4]);
        $this->healthyHomesDueSoon($tenants[5]->property);

        // Near misses: similar-looking situations that should NOT be flagged.
        $this->paidOneDayLateOnce($tenants[6]);
        $this->rentDueYesterday($tenants[7]);
        $this->oneOffOvenRepair($tenants[8]->property);
        $this->recentJobsInDifferentCategories($tenants[9]->property);
        $this->roofingJobsSpreadBeyondWindow($tenants[10]->property);
        $this->leaseEndingWithRenewalOffered($tenants[11]);
        $this->inspectionDueOutsideWindow($tenants[12]->property);
        $this->healthyHomesDueOutsideWindow($tenants[13]->property);

        // Everyone else pays on time, every week.
        foreach ($tenants as $tenant) {
            if (! $tenant->rentPayments()->exists()) {
                $this->seedWeeklyRent($tenant, $this->today->subDays($tenant->id % 7));
            }
        }
    }

    /**
     * A property and tenant with nothing wrong: compliance and inspection well ahead,
     * a 12-month lease with 3.5-6 months left (outside the 90-day lease window), and a
     * couple of unremarkable past repairs.
     */
    private function createHealthyTenancy(int $index, string $address, string $suburb, string $city, int $rent): Tenant
    {
        $property = Property::factory()->create([
            'address' => $address,
            'suburb' => $suburb,
            'city' => $city,
            'healthy_homes_compliance_due' => $this->today->addDays(100 + $index * 11),
            'last_inspection_date' => $this->today->subDays(30 + $index * 2),
            'next_inspection_due' => $this->today->addDays(60 - $index * 2),
        ]);

        // Started 185-261 days ago: about 26 weeks of rent history, and 104-180 days left.
        $leaseStart = $this->today->subDays(185 + $index * 4);

        $tenant = Tenant::factory()->for($property)->create([
            'lease_start' => $leaseStart,
            'lease_end' => $leaseStart->addYear(),
            'weekly_rent' => $rent,
        ]);

        // Maintenance scenarios (2, 8, 9, 10) get their own jobs instead.
        if (! in_array($index, [2, 8, 9, 10], true)) {
            $this->addBackgroundRepairs($property, $index);
        }

        return $tenant;
    }

    /**
     * At most one job per property in any 90-day window, so these can never trigger a signal.
     */
    private function addBackgroundRepairs(Property $property, int $index): void
    {
        $repairs = [
            [MaintenanceCategory::Plumbing, 'Dripping shower mixer, cartridge replaced', 210],
            [MaintenanceCategory::Electrical, 'Faulty hallway light switch replaced', 145],
            [MaintenanceCategory::Roofing, 'Blocked gutters and downpipe cleared', 180],
            [MaintenanceCategory::Appliance, 'Rangehood fan motor replaced', 230],
            [MaintenanceCategory::Other, 'Sticking ranchslider wheels replaced', 165],
        ];

        [$category, $description, $cost] = $repairs[$index % count($repairs)];
        $this->addJob($property, $category, $description, $cost, daysAgo: 120 + $index * 5);

        if ($index % 2 === 0) {
            [$category, $description, $cost] = $repairs[($index + 1) % count($repairs)];
            $this->addJob($property, $category, $description, $cost, daysAgo: 15 + $index);
        }
    }

    // ---------------------------------------------------------------------
    // Planted problems
    // ---------------------------------------------------------------------

    /** 1. Six months of perfect payments, then this week's rent is 3 days late. Likely an oversight. */
    private function onTimePayerNowThreeDaysLate(Tenant $tenant): void
    {
        $this->seedWeeklyRent($tenant, $this->today->subDays(3), fn (int $weeksAgo) => $weeksAgo === 0 ? null : 0);
    }

    /** 2. Often pays late, and has now missed two weeks: the oldest is 11 days overdue. Serious. */
    private function habitualLatePayerNowElevenDaysLate(Tenant $tenant): void
    {
        $this->seedWeeklyRent($tenant, $this->today->subDays(4), fn (int $weeksAgo) => $weeksAgo <= 1
            ? null
            : self::HABITUAL_LATE_PATTERN[$weeksAgo % count(self::HABITUAL_LATE_PATTERN)]);
    }

    /** 3. Three plumbing call-outs in 60 days that sound like one hidden leak. */
    private function threePlumbingJobsInSixtyDays(Property $property): void
    {
        $this->addJob($property, MaintenanceCategory::Plumbing, 'Leaking kitchen mixer tap, washer replaced', 185, daysAgo: 52);
        $this->addJob($property, MaintenanceCategory::Plumbing, 'Blocked bathroom drain, water backing up into shower', 240, daysAgo: 29);
        $this->addJob($property, MaintenanceCategory::Plumbing, 'Water stain spreading on ceiling below bathroom', 410, daysAgo: 6);
    }

    /** 4. Routine inspection was due three weeks ago. */
    private function inspectionOverdue(Property $property): void
    {
        $property->update([
            'last_inspection_date' => $this->today->subDays(112),
            'next_inspection_due' => $this->today->subDays(21),
        ]);
    }

    /** 5. Lease ends in 55 days and nobody has offered a renewal. */
    private function leaseEndingWithNoRenewal(Tenant $tenant): void
    {
        $leaseEnd = $this->today->addDays(55);

        $tenant->update([
            'lease_start' => $leaseEnd->subYear(),
            'lease_end' => $leaseEnd,
            'renewal_offered_at' => null,
        ]);
    }

    /** 6. Healthy Homes compliance due in 12 days. */
    private function healthyHomesDueSoon(Property $property): void
    {
        $property->update(['healthy_homes_compliance_due' => $this->today->addDays(12)]);
    }

    // ---------------------------------------------------------------------
    // Near misses (must NOT be flagged)
    // ---------------------------------------------------------------------

    private function paidOneDayLateOnce(Tenant $tenant): void
    {
        $this->seedWeeklyRent($tenant, $this->today->subDays(2), fn (int $weeksAgo) => $weeksAgo === 6 ? 1 : 0);
    }

    private function rentDueYesterday(Tenant $tenant): void
    {
        $this->seedWeeklyRent($tenant, $this->today->subDay(), fn (int $weeksAgo) => $weeksAgo === 0 ? null : 0);
    }

    private function oneOffOvenRepair(Property $property): void
    {
        $this->addJob($property, MaintenanceCategory::Appliance, 'Oven element failed, replaced', 260, daysAgo: 20);
    }

    private function recentJobsInDifferentCategories(Property $property): void
    {
        $this->addJob($property, MaintenanceCategory::Plumbing, 'Toilet cistern running constantly', 165, daysAgo: 70);
        $this->addJob($property, MaintenanceCategory::Electrical, 'Heat pump isolator tripping', 190, daysAgo: 40);
        $this->addJob($property, MaintenanceCategory::Plumbing, 'Outside garden tap leaking', 120, daysAgo: 12);
    }

    private function roofingJobsSpreadBeyondWindow(Property $property): void
    {
        $this->addJob($property, MaintenanceCategory::Roofing, 'Storm damage, two roofing iron sheets lifted', 950, daysAgo: 150);
        $this->addJob($property, MaintenanceCategory::Roofing, 'Leak above bedroom window after southerly', 320, daysAgo: 80);
        $this->addJob($property, MaintenanceCategory::Roofing, 'Flashing resealed around chimney', 280, daysAgo: 30);
    }

    private function leaseEndingWithRenewalOffered(Tenant $tenant): void
    {
        $leaseEnd = $this->today->addDays(45);

        $tenant->update([
            'lease_start' => $leaseEnd->subYear(),
            'lease_end' => $leaseEnd,
            'renewal_offered_at' => $this->today->subDays(10),
        ]);
    }

    private function inspectionDueOutsideWindow(Property $property): void
    {
        $property->update(['next_inspection_due' => $this->today->addDays(25)]);
    }

    private function healthyHomesDueOutsideWindow(Property $property): void
    {
        $property->update(['healthy_homes_compliance_due' => $this->today->addDays(60)]);
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    /**
     * Weekly rent for up to 26 weeks back from $latestDueDate (never before the lease started).
     *
     * @param  (Closure(int): ?int)|null  $daysLate  Given "weeks ago", returns days late, or null if still unpaid.
     */
    private function seedWeeklyRent(Tenant $tenant, CarbonImmutable $latestDueDate, ?Closure $daysLate = null): void
    {
        $daysLate ??= fn () => 0;

        for ($weeksAgo = 0; $weeksAgo < 26; $weeksAgo++) {
            $dueDate = $latestDueDate->subWeeks($weeksAgo);

            if ($dueDate->lt($tenant->lease_start)) {
                break;
            }

            $late = $daysLate($weeksAgo);

            RentPayment::create([
                'tenant_id' => $tenant->id,
                'due_date' => $dueDate,
                'amount_due' => $tenant->weekly_rent,
                'paid_date' => $late === null ? null : $dueDate->addDays($late),
                'amount_paid' => $late === null ? 0 : $tenant->weekly_rent,
            ]);
        }
    }

    private function addJob(Property $property, MaintenanceCategory $category, string $description, int $cost, int $daysAgo): void
    {
        MaintenanceJob::create([
            'property_id' => $property->id,
            'category' => $category,
            'description' => $description,
            'reported_at' => $this->today->subDays($daysAgo),
            'cost' => $cost,
        ]);
    }
}
