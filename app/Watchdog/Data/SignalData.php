<?php

namespace App\Watchdog\Data;

use App\Enums\SignalType;

/**
 * A problem found by a check, before it is stored.
 *
 * Checks return these plain objects instead of saving models themselves,
 * which keeps each check a pure "read data, return findings" function.
 */
final readonly class SignalData
{
    /**
     * @param  array<string, mixed>  $facts
     */
    public function __construct(
        public SignalType $type,
        public int $propertyId,
        public ?int $tenantId,
        public string $fingerprint,
        public array $facts,
    ) {}
}
