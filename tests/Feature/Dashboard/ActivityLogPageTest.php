<?php

use App\Models\ActivityLog;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->actingAs(User::factory()->create(['name' => 'Pat Manager']));
});

it('shows the activity log newest first, in NZ time', function () {
    // 2026-06-14 21:30 UTC is 9:30am on Monday 15 June in NZ (NZST, UTC+12).
    $this->travelTo(now()->parse('2026-06-14 21:30:00', 'UTC'));
    $issue = assessedIssue();
    ActivityLog::create(['event' => 'scan_completed', 'description' => 'Scan', 'context' => ['signals_found' => 6]]);
    ActivityLog::create([
        'event' => 'ai_call',
        'description' => 'AI call',
        'signal_id' => $issue->id,
        'context' => ['outcome' => 'ok', 'input_tokens' => 2258, 'output_tokens' => 289, 'latency_ms' => 5117],
    ]);

    $this->get(route('activity.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('activity/Index')
        ->has('entries.data', 2)
        ->where('entries.data.0.event', 'ai_call')
        ->where('entries.data.0.category', 'ai')
        ->where('entries.data.0.issue_type', 'Late rent')
        ->where('entries.data.0.context.input_tokens', 2258)
        ->where('entries.data.0.time', '9:30 am')
        ->where('entries.data.0.date_label', 'Monday 15 June 2026')
        ->where('entries.data.1.event', 'scan_completed'));
});

it('filters by category', function () {
    ActivityLog::create(['event' => 'scan_completed', 'description' => 'Scan']);
    ActivityLog::create(['event' => 'ai_call', 'description' => 'AI call']);
    ActivityLog::create(['event' => 'action_approved', 'description' => 'Approved']);

    $this->get(route('activity.index', ['filter' => 'decisions']))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('filter', 'decisions')
        ->has('entries.data', 1)
        ->where('entries.data.0.event', 'action_approved'));
});

it('ignores an unknown filter', function () {
    ActivityLog::create(['event' => 'scan_completed', 'description' => 'Scan']);

    $this->get(route('activity.index', ['filter' => 'nonsense']))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('filter', 'all')
        ->has('entries.data', 1));
});
