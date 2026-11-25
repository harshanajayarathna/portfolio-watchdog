<?php

use App\Models\ActivityLog;
use App\Models\Property;
use App\Models\ProposedAction;
use App\Models\Signal;
use App\Models\User;

beforeEach(function () {
    $this->travelTo(scanDate());
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    // Some "used" demo state: an issue, a decision and log entries.
    assessedIssue('high');
    ActivityLog::create(['event' => 'scan_completed', 'description' => 'Earlier scan']);
});

it('resets the demo to a fresh 20-property portfolio, keeping users', function () {
    $this->post(route('demo.reset'))
        ->assertRedirect(route('dashboard'))
        ->assertInertiaFlash('toast.message', 'Demo data reset. Run a scan to find issues.');

    expect(Property::count())->toBe(20)
        ->and(Signal::count())->toBe(0)
        ->and(ProposedAction::count())->toBe(0)
        ->and(User::count())->toBe(1)
        ->and(ActivityLog::pluck('event')->all())->toBe(['demo_reset']);
});

it('is available as a command too', function () {
    $this->artisan('watchdog:reset-demo', ['--force' => true])
        ->expectsOutputToContain('Demo data reset')
        ->assertSuccessful();

    expect(Signal::count())->toBe(0)
        ->and(Property::count())->toBe(20);
});

it('can be switched off (it is off in production by default)', function () {
    config(['watchdog.demo_reset_enabled' => false]);

    $this->post(route('demo.reset'))->assertForbidden();
    $this->artisan('watchdog:reset-demo', ['--force' => true])->assertFailed();

    expect(Signal::count())->toBe(1);
});
