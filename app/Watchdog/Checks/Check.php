<?php

namespace App\Watchdog\Checks;

use App\Watchdog\Data\SignalData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A rule check: plain PHP that finds facts. No AI, no side effects.
 */
interface Check
{
    /**
     * "Today" is passed in rather than read from the clock, so tests can pick any date.
     *
     * @return Collection<int, SignalData>
     */
    public function run(CarbonImmutable $today): Collection;
}
