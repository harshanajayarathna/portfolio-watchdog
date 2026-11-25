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
 * Flags properties whose Healthy Homes compliance is overdue or due within `window_days`.
 */
class ComplianceDueCheck implements Check
{
    use DescribesDueDate;

    public function run(CarbonImmutable $today): Collection
    {
        $windowDays = Config::integer('watchdog.compliance_due.window_days');

        return Property::query()
            ->whereDate('healthy_homes_compliance_due', '<=', $today->addDays($windowDays))
            ->orderBy('healthy_homes_compliance_due')
            ->with('tenants')
            ->get()
            ->map(fn (Property $property) => $this->signalFor($property, $today))
            ->values();
    }

    private function signalFor(Property $property, CarbonImmutable $today): SignalData
    {
        $dueDate = $property->healthy_homes_compliance_due;
        $due = $this->describeDueDate($dueDate, $today);
        $tenant = $property->currentTenant($today);

        return new SignalData(
            type: SignalType::ComplianceDue,
            propertyId: $property->id,
            tenantId: $tenant?->id,
            fingerprint: "compliance_due:property:{$property->id}:due:{$dueDate->toDateString()}:{$due['status']}",
            facts: [
                'requirement' => 'Healthy Homes Standards compliance',
                'occupied' => $tenant !== null,
                // Compliance work usually needs access to the home, which means contacting the tenant.
                'tenant_first_name' => $tenant?->firstName(),
                'compliance_due' => $dueDate->toDateString(),
                ...$due,
            ],
        );
    }
}
