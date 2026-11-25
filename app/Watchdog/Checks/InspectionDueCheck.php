<?php

namespace App\Watchdog\Checks;

use App\Enums\SignalType;
use App\Models\Property;
use App\Watchdog\Checks\Concerns\DescribesDueDate;
use App\Watchdog\Data\SignalData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;

/**
 * Flags properties whose routine inspection is overdue or due within `window_days`.
 */
class InspectionDueCheck implements Check
{
    use DescribesDueDate;

    public function run(CarbonImmutable $today): Collection
    {
        $windowDays = Config::integer('watchdog.inspection_due.window_days');

        return Property::query()
            ->whereDate('next_inspection_due', '<=', $today->addDays($windowDays))
            ->orderBy('next_inspection_due')
            ->with('tenants')
            ->get()
            ->map(fn (Property $property) => $this->signalFor($property, $today))
            ->values();
    }

    private function signalFor(Property $property, CarbonImmutable $today): SignalData
    {
        $due = $this->describeDueDate($property->next_inspection_due, $today);
        $tenant = $property->currentTenant($today);

        return new SignalData(
            type: SignalType::InspectionDue,
            propertyId: $property->id,
            tenantId: $tenant?->id,
            // Includes the status, so "due soon" escalating to "overdue" raises a fresh signal.
            fingerprint: "inspection_due:property:{$property->id}:due:{$property->next_inspection_due->toDateString()}:{$due['status']}",
            facts: [
                // Stated outright so the AI never has to guess what a missing name means.
                'occupied' => $tenant !== null,
                // The inspection notice goes to the tenant, so the AI needs a name to address it to.
                'tenant_first_name' => $tenant?->firstName(),
                'next_inspection_due' => $property->next_inspection_due->toDateString(),
                'last_inspection_date' => $property->last_inspection_date?->toDateString(),
                'days_since_last_inspection' => $property->last_inspection_date
                    ? (int) $property->last_inspection_date->diffInDays($today)
                    : null,
                ...$due,
            ],
        );
    }
}
