<?php

namespace App\Watchdog\Checks;

use App\Enums\SignalType;
use App\Models\MaintenanceJob;
use App\Watchdog\Data\SignalData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;

/**
 * Flags a property with `min_jobs` or more jobs of the same category within `window_days`.
 * Repeated plumbing call-outs often point to one underlying problem.
 */
class RepeatMaintenanceCheck implements Check
{
    public function run(CarbonImmutable $today): Collection
    {
        $windowDays = Config::integer('watchdog.repeat_maintenance.window_days');
        $minJobs = Config::integer('watchdog.repeat_maintenance.min_jobs');

        return MaintenanceJob::query()
            ->whereDate('reported_at', '>=', $today->subDays($windowDays))
            ->whereDate('reported_at', '<=', $today)
            ->orderBy('reported_at')
            ->with('property.tenants')
            ->get()
            ->groupBy(fn (MaintenanceJob $job) => $job->property_id.':'.$job->category->value)
            ->filter(fn (Collection $jobs) => $jobs->count() >= $minJobs)
            ->map(fn (Collection $jobs) => $this->signalFor($jobs, $windowDays, $today))
            ->values();
    }

    /**
     * @param  Collection<int, MaintenanceJob>  $jobs  Same property and category, oldest first.
     */
    private function signalFor(Collection $jobs, int $windowDays, CarbonImmutable $today): SignalData
    {
        /** @var MaintenanceJob $first */
        $first = $jobs->first();
        /** @var MaintenanceJob $latest */
        $latest = $jobs->last();
        $category = $latest->category->value;
        $tenant = $latest->property->currentTenant($today);

        return new SignalData(
            type: SignalType::RepeatMaintenance,
            propertyId: $latest->property_id,
            tenantId: $tenant?->id,
            // Includes the latest job, so one more repeat job raises a fresh signal.
            fingerprint: "repeat_maintenance:property:{$latest->property_id}:{$category}:job:{$latest->id}",
            facts: [
                'occupied' => $tenant !== null,
                // A tradesperson visit means arranging access with the tenant.
                'tenant_first_name' => $tenant?->firstName(),
                'category' => $category,
                'job_count' => $jobs->count(),
                'window_days' => $windowDays,
                'days_between_first_and_latest' => (int) $first->reported_at->diffInDays($latest->reported_at),
                'total_cost' => round($jobs->sum(fn (MaintenanceJob $job) => (float) $job->cost), 2),
                'jobs' => $jobs->map(fn (MaintenanceJob $job) => [
                    'reported_at' => $job->reported_at->toDateString(),
                    'description' => $job->description,
                    'cost' => (float) $job->cost,
                ])->values()->all(),
            ],
        );
    }
}
