# Portfolio Watchdog

An AI agent that scans a property management portfolio daily, finds problems before the
property manager notices them, explains why they matter, and proposes actions for a human to approve.

> **Rules find the facts, AI does the judgement, a human approves anything important.**

_Full documentation (architecture, evals, limitations, next steps) is coming in a later phase._

## Running locally

Requirements: PHP 8.3+, Composer, Node.js 22+.

> **Check your PHP version first.** If you have more than one PHP installed (for example
> Laravel Herd and XAMPP), an older one such as XAMPP's PHP 7.4 may come first on your `PATH`.
> Run `php -v` and make sure it shows 8.3 or newer before running any command below.

```bash
php -v                          # must be 8.3+
composer install
npm install
cp .env.example .env            # then set ANTHROPIC_API_KEY in .env
php artisan key:generate
php artisan migrate:fresh --seed
composer run dev                # app on http://localhost:8000
```

### Running a scan

```bash
php artisan watchdog:scan
```

This runs the rule checks, stores any new issues, then asks Claude to assess each new issue
and propose actions. Running it again is safe: known issues are skipped and never sent to the
AI twice. If the API key or model is wrong, the scan stops with a clear error and the issues
it found are assessed on the next run.

### Daily schedule

The scan is scheduled for **7:00am New Zealand time** every day (`routes/console.php`),
including across daylight saving changes. Locally, run the scheduler with:

```bash
php artisan schedule:work       # or check it with: php artisan schedule:list
```

In production, add the standard Laravel cron entry: `* * * * * php artisan schedule:run`.

### Using the dashboard

- **Today's issues**: one card per issue, most urgent first. The priority colour, address
  and a one-line summary are visible at a glance; "Why?" opens the AI's reasoning next to
  the facts it was based on. Each proposed action (one or two per issue) has its own
  **Approve**, **Edit** (then approve) and **Dismiss**. Approving never sends a real email or
  text: the message is recorded in the activity log as a simulated send.
- **Run scan now** runs the same scan as the daily schedule.
- **Activity log**: every scan, AI call (model, tokens, latency, outcome) and human decision.

### Evals

`resources/evals/scenarios.php` holds 19 scenarios with known good answers: the six planted
problems, near misses, edge cases and two prompt-injection attempts. Each answer from the real
model is scored by plain-PHP checks: priority in an accepted set, actions matching an accepted
set, required facts present, forbidden phrases absent from the drafts, greeting names taken
from the input, and the right human-approval requirement.

```bash
php artisan watchdog:eval                                  # all scenarios (~2 minutes, ~$0.20)
php artisan watchdog:eval --repeat=3                       # consistency across runs
php artisan watchdog:eval --only=lease_notice_deadline_passed
```

Every run is stored with its model, prompt version, score, tokens and cost estimate, and shown
on the **Evals** page with its history. Evals call the real API, so they are **not** part of
`php artisan test`; the runner and checks themselves are tested with faked HTTP.

### Resetting the demo

To start a recording from a clean state, use **Reset demo** on the issues page, or:

```bash
php artisan watchdog:reset-demo
```

This deletes all issues, decisions and the activity log, and re-seeds the 20 properties.
Users are kept, so you stay logged in. It is disabled when `APP_ENV=production` unless
`WATCHDOG_DEMO_RESET=true`.

### Demo login

| Email              | Password   |
| ------------------ | ---------- |
| `demo@example.com` | `password` |

### Tests

```bash
php artisan test
```

The tests never call the real Claude API: HTTP is faked, stray requests fail the test, and
`phpunit.xml` supplies a dummy API key. Running the suite costs nothing.

## Known limitations

- **Legal points from the model's own knowledge.** The prompt gives the AI a short summary of
  relevant New Zealand rules, but it may also raise legal points from its general knowledge
  (for example, the "rent 5 working days late on three occasions" ground). These are framed
  cautiously and every message is reviewed by a human, but they are not checked against an
  approved source. In production I would give the AI an approved rules summary maintained by
  the business and instruct it to rely only on that.
- **Numbers can blur in summaries.** The AI occasionally restates facts loosely, for example
  "15 of 26 weeks were paid late" when the facts say 15 of the 24 payments made in that
  26-week period. Phrase checks can't catch this reliably. In production, the rule checks
  would include pre-computed summary phrases in the facts (e.g. "15 of 24 payments late") for
  the AI to quote rather than derive.

## Demo data

`database/seeders/PortfolioSeeder.php` creates 20 Wellington-region rentals with six planted
problems and several "near misses" that should **not** be flagged. All dates are relative to
today (NZ time), so the demo works whenever you seed it.

| Planted problem                                   | Property                     |
| ------------------------------------------------- | ---------------------------- |
| On-time payer, now 3 days late (likely oversight) | 14 Upland Road, Kelburn      |
| Habitual late payer, now 11 days late (serious)   | 27 Constable Street, Newtown |
| 3 plumbing jobs in 60 days                        | 8 Campbell Street, Karori    |
| Routine inspection 21 days overdue                | 52 The Parade, Island Bay    |
| Lease ends in 55 days, no renewal offered         | 113 Miramar Avenue, Miramar  |
| Healthy Homes compliance due in 12 days           | 41 Jackson Street, Petone    |
