<?php

namespace App\Watchdog\Checks;

use App\Enums\SignalType;
use App\Models\Tenant;
use App\Watchdog\Data\SignalData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;

/**
 * Flags leases ending within `window_days` where no renewal has been offered yet.
 */
class LeaseExpiryCheck implements Check
{
    public function run(CarbonImmutable $today): Collection
    {
        $windowDays = Config::integer('watchdog.lease_expiry.window_days');

        return Tenant::query()
            ->whereNull('renewal_offered_at')
            ->whereDate('lease_end', '>=', $today)
            ->whereDate('lease_end', '<=', $today->addDays($windowDays))
            ->orderBy('lease_end')
            ->get()
            ->map(fn (Tenant $tenant) => $this->signalFor($tenant, $today))
            ->values();
    }

    private function signalFor(Tenant $tenant, CarbonImmutable $today): SignalData
    {
        // The rule calculates the notice window; the AI only reasons about it.
        $noticeWindowOpens = $tenant->lease_end->subDays(Config::integer('watchdog.lease_expiry.notice_period_opens_days_before_end'));
        $noticeDeadline = $tenant->lease_end->subDays(Config::integer('watchdog.lease_expiry.notice_period_closes_days_before_end'));

        return new SignalData(
            type: SignalType::LeaseExpiry,
            propertyId: $tenant->property_id,
            tenantId: $tenant->id,
            fingerprint: "lease_expiry:tenant:{$tenant->id}:ends:{$tenant->lease_end->toDateString()}",
            facts: [
                'tenant_name' => $tenant->name,
                'tenant_first_name' => $tenant->firstName(),
                'lease_start' => $tenant->lease_start->toDateString(),
                'lease_end' => $tenant->lease_end->toDateString(),
                'days_until_lease_end' => (int) $today->diffInDays($tenant->lease_end),
                'tenancy_length_months' => (int) $tenant->lease_start->diffInMonths($today),
                'weekly_rent' => (float) $tenant->weekly_rent,
                'renewal_offered' => false,
                'notice_window_opens' => $noticeWindowOpens->toDateString(),
                'notice_deadline' => $noticeDeadline->toDateString(),
                // Negative once the deadline has passed.
                'days_until_notice_deadline' => (int) $today->diffInDays($noticeDeadline),
                'inside_notice_window' => $today->betweenIncluded($noticeWindowOpens, $noticeDeadline),
            ],
        );
    }
}
