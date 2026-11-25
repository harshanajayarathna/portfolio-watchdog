<?php

namespace App\Watchdog\Data;

use App\Models\Signal;
use Illuminate\Support\Collection;

final readonly class ScanResult
{
    /**
     * @param  int  $signalsFound  Everything the checks reported, including ones already stored.
     * @param  Collection<int, Signal>  $newSignals  Only the signals stored by this scan.
     */
    public function __construct(
        public int $signalsFound,
        public Collection $newSignals,
    ) {}

    public function duplicatesSkipped(): int
    {
        return $this->signalsFound - $this->newSignals->count();
    }
}
