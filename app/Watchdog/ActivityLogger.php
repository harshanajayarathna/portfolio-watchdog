<?php

namespace App\Watchdog;

use App\Models\ActivityLog;

/**
 * Writes the audit trail: every scan, AI call and human decision.
 */
class ActivityLogger
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function log(
        string $event,
        string $description,
        array $context = [],
        ?int $signalId = null,
        ?int $userId = null,
    ): ActivityLog {
        return ActivityLog::create([
            'event' => $event,
            'description' => $description,
            'context' => $context,
            'signal_id' => $signalId,
            'user_id' => $userId,
        ]);
    }
}
