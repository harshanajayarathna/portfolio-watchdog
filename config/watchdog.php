<?php

/*
|--------------------------------------------------------------------------
| Portfolio Watchdog
|--------------------------------------------------------------------------
|
| Thresholds used by the rule checks. These are business rules, so they
| live in one place where a property manager could review them.
|
*/

return [

    // The portfolio is in New Zealand, so "today" means today in NZ.
    'timezone' => 'Pacific/Auckland',

    // Allow "Reset demo data" (UI button and watchdog:reset-demo). Off in production by default.
    'demo_reset_enabled' => (bool) env('WATCHDOG_DEMO_RESET', env('APP_ENV', 'production') !== 'production'),

    'late_rent' => [
        // Rent this many days overdue (or more) is flagged. 1-2 days is treated as normal noise.
        'min_days_late' => 3,
        // How much payment history to include in the facts.
        'history_weeks' => 26,
    ],

    'repeat_maintenance' => [
        'window_days' => 90,
        'min_jobs' => 3,
    ],

    'inspection_due' => [
        // Flag inspections that are overdue or due within this many days.
        'window_days' => 14,
    ],

    'lease_expiry' => [
        // Flag leases ending within this many days with no renewal offered.
        // 90 days gives the owner time to decide well before any notice deadline.
        'window_days' => 90,
        // Tenancy Services: a landlord's notice not to continue a fixed-term tenancy must be
        // given in the "effective period", 90 to 21 days before the end date. If no notice is
        // given, the tenancy becomes periodic. These are legal rules, kept here so a law change
        // is a config change.
        'notice_period_opens_days_before_end' => 90,
        'notice_period_closes_days_before_end' => 21,
    ],

    'compliance_due' => [
        // Flag Healthy Homes compliance due (or overdue) within this many days.
        'window_days' => 30,
    ],

];
