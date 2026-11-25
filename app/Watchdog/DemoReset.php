<?php

namespace App\Watchdog;

use App\Models\User;
use App\Watchdog\Exceptions\ScanAlreadyRunning;
use Database\Seeders\PortfolioSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * Puts the demo back to a clean start: removes all issues, decisions and the activity log,
 * and re-seeds the 20-property portfolio. Users (and so logins) are kept.
 */
class DemoReset
{
    /** Child tables first, so foreign keys are never violated. */
    private const TABLES = [
        'activity_log',
        'proposed_actions',
        'signals',
        'maintenance_jobs',
        'rent_payments',
        'tenants',
        'properties',
    ];

    public function __construct(private ActivityLogger $logger) {}

    /**
     * Off in production unless explicitly enabled (WATCHDOG_DEMO_RESET=true).
     */
    public static function isEnabled(): bool
    {
        return Config::boolean('watchdog.demo_reset_enabled');
    }

    /**
     * @throws ScanAlreadyRunning
     */
    public function reset(?User $user = null): void
    {
        // Same lock as a scan: resetting halfway through a scan would leave a mess.
        $lock = Cache::lock(WatchdogRun::LOCK_NAME, 60);

        if (! $lock->get()) {
            throw new ScanAlreadyRunning;
        }

        try {
            DB::transaction(function () {
                foreach (self::TABLES as $table) {
                    DB::table($table)->delete();
                }
            });

            app(PortfolioSeeder::class)->run();
        } finally {
            $lock->release();
        }

        $this->logger->log(
            event: 'demo_reset',
            description: 'Demo data reset: the 20-property portfolio was re-seeded.',
            userId: $user?->id,
        );
    }
}
