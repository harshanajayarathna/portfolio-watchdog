<?php

namespace App\Watchdog\Data;

/**
 * What one full run (rule checks + AI reasoning) did.
 */
final readonly class RunResult
{
    public function __construct(
        public ScanResult $scan,
        public int $reasoned,
        public int $needsReview,
        // Signals still "new" because the run stopped early; the next run picks them up.
        public int $leftForNextRun,
        public ?string $stoppedReason = null,
    ) {}

    public function stopped(): bool
    {
        return $this->stoppedReason !== null;
    }

    public function description(): string
    {
        $found = $this->scan->signalsFound;
        $new = $this->scan->newSignals->count();
        $known = $this->scan->duplicatesSkipped();

        return "Found {$found} issues ({$new} new, {$known} already known). "
            ."AI reasoned about {$this->reasoned}; {$this->needsReview} need human review.";
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'signals_found' => $this->scan->signalsFound,
            'new_signals' => $this->scan->newSignals->count(),
            'duplicates_skipped' => $this->scan->duplicatesSkipped(),
            'reasoned' => $this->reasoned,
            'needs_review' => $this->needsReview,
            'left_for_next_run' => $this->leftForNextRun,
            'stopped_reason' => $this->stoppedReason,
        ];
    }
}
