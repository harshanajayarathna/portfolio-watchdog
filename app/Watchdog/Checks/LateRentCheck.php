<?php

namespace App\Watchdog\Checks;

use App\Enums\SignalType;
use App\Models\RentPayment;
use App\Models\Tenant;
use App\Watchdog\Data\SignalData;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;

/**
 * Flags tenants whose oldest unpaid rent is at least `min_days_late` days overdue.
 *
 * The facts include the tenant's payment history, because "3 days late" means something
 * very different for a tenant who has never missed a payment than for one who often does.
 * Judging that difference is left to the AI; this check just supplies the numbers.
 */
class LateRentCheck implements Check
{
    public function run(CarbonImmutable $today): Collection
    {
        $minDaysLate = Config::integer('watchdog.late_rent.min_days_late');
        $cutoff = $today->subDays($minDaysLate);

        return Tenant::query()
            ->whereHas('rentPayments', fn (Builder $query) => $query
                ->whereNull('paid_date')
                ->whereDate('due_date', '<=', $cutoff))
            ->with(['rentPayments' => fn ($query) => $query->orderBy('due_date')])
            ->get()
            ->map(fn (Tenant $tenant) => $this->signalFor($tenant, $today))
            ->values();
    }

    private function signalFor(Tenant $tenant, CarbonImmutable $today): SignalData
    {
        $payments = $tenant->rentPayments;
        $overdue = $payments->filter(fn (RentPayment $payment) => ! $payment->isPaid() && $payment->due_date->lt($today));
        $oldest = $overdue->firstOrFail();

        return new SignalData(
            type: SignalType::LateRent,
            propertyId: $tenant->property_id,
            tenantId: $tenant->id,
            // Same oldest unpaid payment = same arrears episode, even if more weeks go unpaid.
            fingerprint: "late_rent:tenant:{$tenant->id}:due:{$oldest->due_date->toDateString()}",
            facts: [
                'tenant_name' => $tenant->name,
                'tenant_first_name' => $tenant->firstName(),
                'weekly_rent' => (float) $tenant->weekly_rent,
                'days_late' => (int) $oldest->due_date->diffInDays($today),
                'oldest_unpaid_due_date' => $oldest->due_date->toDateString(),
                'unpaid_payments' => $overdue->count(),
                'amount_overdue' => round($overdue->sum(fn (RentPayment $payment) => $payment->amountOutstanding()), 2),
                'payment_history' => $this->history($payments, $today),
            ],
        );
    }

    /**
     * Summary of paid rent over the last `history_weeks` weeks.
     *
     * @param  EloquentCollection<int, RentPayment>  $payments
     * @return array<string, mixed>
     */
    private function history(EloquentCollection $payments, CarbonImmutable $today): array
    {
        $weeks = Config::integer('watchdog.late_rent.history_weeks');
        $since = $today->subWeeks($weeks);

        $paid = $payments->filter(fn (RentPayment $payment) => $payment->isPaid() && $payment->due_date->gte($since));
        $late = $paid->filter(fn (RentPayment $payment) => $payment->daysLate() > 0);

        return [
            'weeks_reviewed' => $weeks,
            'payments_made' => $paid->count(),
            'paid_on_time' => $paid->count() - $late->count(),
            'paid_late' => $late->count(),
            'average_days_late_when_late' => $late->isEmpty() ? 0 : round((float) $late->avg(fn (RentPayment $payment) => $payment->daysLate()), 1),
            'max_days_late' => (int) $late->max(fn (RentPayment $payment) => $payment->daysLate()),
            'recent_payments' => $paid
                ->sortByDesc('due_date')
                ->take(8)
                ->map(fn (RentPayment $payment) => [
                    'due_date' => $payment->due_date->toDateString(),
                    'paid_date' => $payment->paid_date?->toDateString(),
                    'days_late' => $payment->daysLate(),
                ])
                ->values()
                ->all(),
        ];
    }
}
