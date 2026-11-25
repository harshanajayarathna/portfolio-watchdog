<?php

use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

function watchdogScanEvent(): Event
{
    return collect(app(Schedule::class)->events())
        ->sole(fn (Event $event) => str_contains((string) $event->command, 'watchdog:scan'));
}

it('schedules the scan daily at 7am New Zealand time, without overlapping runs', function () {
    $event = watchdogScanEvent();

    expect($event->expression)->toBe('0 7 * * *')
        ->and($event->timezone)->toBe('Pacific/Auckland')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('runs at 7am NZ in both winter and summer (daylight saving)', function (string $nzSevenAm, string $expectedUtc) {
    $sevenAm = CarbonImmutable::parse($nzSevenAm, 'Pacific/Auckland');
    expect($sevenAm->utc()->format('Y-m-d H:i'))->toBe($expectedUtc);

    $this->travelTo($sevenAm);
    expect(watchdogScanEvent()->isDue(app()))->toBeTrue();

    $this->travelTo($sevenAm->subHour());
    expect(watchdogScanEvent()->isDue(app()))->toBeFalse();
})->with([
    'winter (NZST, UTC+12)' => ['2026-06-15 07:00', '2026-06-14 19:00'],
    'summer (NZDT, UTC+13)' => ['2026-12-15 07:00', '2026-12-14 18:00'],
]);
