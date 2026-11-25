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

## Demo data

`database/seeders/PortfolioSeeder.php` creates 20 Wellington-region rentals with six planted
problems and several "near misses" that should **not** be flagged. All dates are relative to
today (NZ time), so the demo works whenever you seed it.

| Planted problem                                   | Property                       |
| ------------------------------------------------- | ------------------------------ |
| On-time payer, now 3 days late (likely oversight) | 14 Upland Road, Kelburn        |
| Habitual late payer, now 11 days late (serious)   | 27 Constable Street, Newtown   |
| 3 plumbing jobs in 60 days                        | 8 Campbell Street, Karori      |
| Routine inspection 21 days overdue                | 52 The Parade, Island Bay      |
| Lease ends in 55 days, no renewal offered         | 113 Miramar Avenue, Miramar    |
| Healthy Homes compliance due in 12 days           | 41 Jackson Street, Petone      |
