<?php

use App\Models\Property;
use App\Models\Signal;
use App\Models\User;
use App\Watchdog\WatchdogRun;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->travelTo(scanDate());
    $this->actingAs(User::factory()->create());

    Property::factory()->create(['next_inspection_due' => scanDate()->subDays(7)]);
});

it('runs a full scan and highlights the new issues', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal()))]);

    $response = $this->post(route('scan.store'));

    $signal = Signal::sole();
    $response->assertRedirect(route('dashboard'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Scan complete: 1 new issue assessed.'])
        ->assertInertiaFlash('newIssueIds', [$signal->id]);
});

it('says so when nothing new was found', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeBody(validProposal()))]);
    $this->post(route('scan.store'));

    $this->post(route('scan.store'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Scan complete: no new issues.'])
        ->assertInertiaFlash('newIssueIds', []);
});

it('shows a clear error when the API key is wrong', function () {
    Http::fake(['api.anthropic.com/*' => Http::response(claudeError('authentication_error', 'invalid x-api-key'), 401)]);

    $this->post(route('scan.store'))->assertInertiaFlash('toast.type', 'error');

    expect(session('inertia.flash_data')['toast']['message'])
        ->toStartWith('Scan stopped:')
        ->toContain('Check ANTHROPIC_API_KEY');
});

it('refuses to start a second scan while one is running', function () {
    Http::fake();
    $lock = Cache::lock(WatchdogRun::LOCK_NAME, 60);
    $lock->get();

    $this->post(route('scan.store'))
        ->assertInertiaFlash('toast', ['type' => 'warning', 'message' => 'A scan is already running. Try again when it has finished.']);

    expect(Signal::count())->toBe(0);
    $lock->release();
});
