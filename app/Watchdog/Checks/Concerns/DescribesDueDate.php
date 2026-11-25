<?php

namespace App\Watchdog\Checks\Concerns;

use Carbon\CarbonImmutable;

trait DescribesDueDate
{
    /**
     * Turns a due date into facts the AI can read without doing date maths:
     * ['status' => 'overdue', 'days_overdue' => 21] or ['status' => 'due_soon', 'days_until_due' => 9].
     *
     * @return array{status: string, days_overdue?: int, days_until_due?: int}
     */
    private function describeDueDate(CarbonImmutable $dueDate, CarbonImmutable $today): array
    {
        if ($dueDate->lt($today)) {
            return ['status' => 'overdue', 'days_overdue' => (int) $dueDate->diffInDays($today)];
        }

        return ['status' => 'due_soon', 'days_until_due' => (int) $today->diffInDays($dueDate)];
    }
}
