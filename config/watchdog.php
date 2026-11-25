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
    ],

    'compliance_due' => [
        // Flag Healthy Homes compliance due (or overdue) within this many days.
        'window_days' => 30,
    ],

];
