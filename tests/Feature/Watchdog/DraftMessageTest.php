<?php

use App\Models\User;
use App\Watchdog\DraftMessage;

it('signs the message with the sender\'s name', function () {
    $sender = new User(['name' => 'Demo Manager']);

    expect(DraftMessage::signedBy("Thanks,\n[Property Manager]", $sender))->toBe("Thanks,\nDemo Manager")
        ->and(DraftMessage::signedBy('Thanks, [property manager]', $sender))->toBe('Thanks, Demo Manager');
});

it('finds placeholders a human must fill in', function () {
    expect(DraftMessage::placeholders('Can we visit on [date/time]? Room: [room]. Again: [date/time]'))
        ->toBe(['[date/time]', '[room]']);
});

it('finds nothing in a finished message', function () {
    expect(DraftMessage::placeholders("Hi Sam, see you Friday at 10am.\nDemo Manager"))->toBe([]);
});

it('does not treat long bracketed text as a placeholder', function () {
    expect(DraftMessage::placeholders('[This is a long aside that is clearly part of the message, not a placeholder]'))->toBe([]);
});
