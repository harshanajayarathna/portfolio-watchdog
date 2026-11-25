<?php

namespace App\Watchdog;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;

class PortfolioClock
{
    /**
     * Today's date in New Zealand, at midnight in the app timezone.
     *
     * Our date columns (due_date, lease_end, ...) have no timezone, so "today" must be a
     * plain calendar date too. Otherwise, before midday in NZ, the UTC date is still
     * yesterday and every "days late" calculation would be off by one.
     */
    public static function today(): CarbonImmutable
    {
        $nzDate = CarbonImmutable::now(Config::string('watchdog.timezone'))->toDateString();

        return CarbonImmutable::parse($nzDate);
    }
}
