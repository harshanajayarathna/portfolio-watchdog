<?php

namespace App\Providers;

use App\Watchdog\Checks\Check;
use App\Watchdog\Checks\ComplianceDueCheck;
use App\Watchdog\Checks\InspectionDueCheck;
use App\Watchdog\Checks\LateRentCheck;
use App\Watchdog\Checks\LeaseExpiryCheck;
use App\Watchdog\Checks\RepeatMaintenanceCheck;
use App\Watchdog\WatchdogScanner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The rule checks the scanner runs. Add a new check here.
        $this->app->when(WatchdogScanner::class)
            ->needs(Check::class)
            ->give([
                LateRentCheck::class,
                RepeatMaintenanceCheck::class,
                InspectionDueCheck::class,
                LeaseExpiryCheck::class,
                ComplianceDueCheck::class,
            ]);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
