<?php

namespace App\Watchdog;

use App\Enums\SignalStatus;
use App\Models\Signal;
use App\Watchdog\Checks\Check;
use App\Watchdog\Data\ScanResult;
use Carbon\CarbonImmutable;

/**
 * Runs every rule check and stores the signals it has not seen before.
 * The list of checks is wired up in AppServiceProvider.
 */
class WatchdogScanner
{
    /** @var list<Check> */
    private array $checks;

    public function __construct(Check ...$checks)
    {
        $this->checks = array_values($checks);
    }

    public function scan(CarbonImmutable $today): ScanResult
    {
        $found = 0;
        $newSignals = collect();

        foreach ($this->checks as $check) {
            foreach ($check->run($today) as $data) {
                $found++;

                // The fingerprint identifies the problem, so a second scan finds the existing row.
                $signal = Signal::firstOrCreate(
                    ['fingerprint' => $data->fingerprint],
                    [
                        'type' => $data->type,
                        'property_id' => $data->propertyId,
                        'tenant_id' => $data->tenantId,
                        'facts' => $data->facts,
                        'status' => SignalStatus::New,
                        'detected_at' => now(),
                    ],
                );

                if ($signal->wasRecentlyCreated) {
                    $newSignals->push($signal);
                }
            }
        }

        return new ScanResult($found, $newSignals);
    }
}
