<?php

namespace App\Watchdog;

use App\Models\User;

/**
 * Placeholders in AI drafts.
 *
 * The AI signs messages "[Property Manager]" because it can't know who will send them: the
 * daily scan runs with nobody logged in. We fill that in with the name of the person viewing
 * or approving the message. Any other [placeholder] (e.g. "[date/time]") needs a human to fill
 * it in, so a message containing one can't be sent.
 */
final class DraftMessage
{
    public const SIGNATURE = '[Property Manager]';

    /** Short text in square brackets on one line, e.g. "[date/time]". */
    private const PLACEHOLDER_PATTERN = '/\[[^\[\]\n]{1,40}\]/';

    public static function signedBy(string $message, User $sender): string
    {
        return str_ireplace(self::SIGNATURE, $sender->name, $message);
    }

    /**
     * @return list<string> Unfilled placeholders, e.g. ['[date/time]'].
     */
    public static function placeholders(string $message): array
    {
        preg_match_all(self::PLACEHOLDER_PATTERN, $message, $matches);

        return array_values(array_unique($matches[0]));
    }
}
