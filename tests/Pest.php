<?php

use App\Models\RentPayment;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Pest-style tests in tests/Feature get the Laravel TestCase and a fresh
| in-memory SQLite database for every test.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * A fixed "today" so date-based tests never depend on when they run.
 */
function scanDate(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-06-15');
}

/**
 * A valid AI proposal, with optional overrides.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function validProposal(array $overrides = []): array
{
    return [
        'priority' => 'low',
        'summary' => 'Reliable tenant is 3 days late; likely an oversight.',
        'reasoning' => 'Six months of on-time payments suggests a missed automatic payment.',
        'actions' => [
            draftAction('text_tenant', 'Hi Sam, just a friendly reminder that this week\'s rent of $650 is outstanding. [Property Manager]'),
        ],
        ...$overrides,
    ];
}

/**
 * One entry of the AI's "actions" list.
 *
 * @return array{action_type: string, draft_message: string|null}
 */
function draftAction(string $actionType, ?string $draftMessage = 'Message'): array
{
    return ['action_type' => $actionType, 'draft_message' => $draftMessage];
}

/**
 * A fake Messages API response body. Pass an array for JSON output, or a string for raw text.
 *
 * @param  array<string, mixed>|string  $output
 * @return array<string, mixed>
 */
function claudeBody(array|string $output, string $stopReason = 'end_turn'): array
{
    return [
        'id' => 'msg_test',
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-sonnet-5-5',
        'content' => [
            // Adaptive thinking adds a thinking block before the answer.
            ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'],
            ['type' => 'text', 'text' => is_array($output) ? json_encode($output) : $output],
        ],
        'stop_reason' => $stopReason,
        'usage' => ['input_tokens' => 1200, 'output_tokens' => 350],
    ];
}

/**
 * A fake Messages API error body.
 *
 * @return array<string, mixed>
 */
function claudeError(string $type, string $message): array
{
    return ['type' => 'error', 'error' => ['type' => $type, 'message' => $message]];
}

/**
 * Creates weekly rent payments, newest first.
 * Each entry in $daysLate is how late that week was paid, or null if still unpaid.
 *
 * Example: weeklyRent($tenant, scanDate()->subDays(3), [null, 0, 0]) means this week's
 * rent (due 3 days ago) is unpaid and the two weeks before were paid on time.
 *
 * @param  array<int, int|null>  $daysLate
 */
function weeklyRent(Tenant $tenant, CarbonImmutable $latestDueDate, array $daysLate): void
{
    foreach ($daysLate as $weeksAgo => $late) {
        $dueDate = $latestDueDate->subWeeks($weeksAgo);

        RentPayment::factory()->for($tenant)->create([
            'due_date' => $dueDate,
            'amount_due' => $tenant->weekly_rent,
            'paid_date' => $late === null ? null : $dueDate->addDays($late),
            'amount_paid' => $late === null ? 0 : $tenant->weekly_rent,
        ]);
    }
}
