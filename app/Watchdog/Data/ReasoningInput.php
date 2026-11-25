<?php

namespace App\Watchdog\Data;

use App\Enums\SignalType;
use App\Models\Signal;
use Carbon\CarbonImmutable;

/**
 * Everything the AI sees about one issue.
 *
 * Kept separate from the Signal model so evals can build inputs from plain arrays,
 * without any database rows.
 */
final readonly class ReasoningInput
{
    /**
     * @param  array<string, mixed>  $facts  From the rule check.
     * @param  array<string, mixed>  $context  Who and where: property, owner, tenant.
     */
    public function __construct(
        public SignalType $type,
        public array $facts,
        public array $context,
        public CarbonImmutable $today,
        public ?int $signalId = null,
    ) {}

    /**
     * Only names and dates are shared with the AI, never emails or phone numbers:
     * it needs a name to draft a message, but not contact details.
     */
    public static function fromSignal(Signal $signal, CarbonImmutable $today): self
    {
        $property = $signal->property;

        $context = [
            'property' => $property->fullAddress(),
            'owner_name' => $property->owner_name,
        ];

        if ($signal->tenant !== null) {
            $context['tenant'] = [
                'name' => $signal->tenant->name,
                'weekly_rent' => (float) $signal->tenant->weekly_rent,
                'lease_end' => $signal->tenant->lease_end->toDateString(),
            ];
        }

        return new self($signal->type, $signal->facts, $context, $today, $signal->id);
    }
}
