<?php

namespace App\Console\Commands;

use App\Watchdog\DemoReset;
use App\Watchdog\Exceptions\ScanAlreadyRunning;
use Illuminate\Console\Command;

class WatchdogResetDemoCommand extends Command
{
    protected $signature = 'watchdog:reset-demo {--force : Skip the confirmation question}';

    protected $description = 'Delete all issues, decisions and the activity log, and re-seed the demo portfolio';

    public function handle(DemoReset $reset): int
    {
        if (! DemoReset::isEnabled()) {
            $this->error('Demo reset is disabled (set WATCHDOG_DEMO_RESET=true to enable it).');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('Delete all issues, decisions and the activity log, and re-seed the portfolio?')) {
            return self::SUCCESS;
        }

        try {
            $reset->reset();
        } catch (ScanAlreadyRunning $e) {
            $this->warn($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Demo data reset. Run `php artisan watchdog:scan` or use "Run scan now" in the app.');

        return self::SUCCESS;
    }
}
