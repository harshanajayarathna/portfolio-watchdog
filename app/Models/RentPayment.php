<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\RentPaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property CarbonImmutable $due_date
 * @property string $amount_due
 * @property CarbonImmutable|null $paid_date
 * @property string $amount_paid
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Tenant $tenant
 */
#[Fillable(['tenant_id', 'due_date', 'amount_due', 'paid_date', 'amount_paid'])]
class RentPayment extends Model
{
    /** @use HasFactory<RentPaymentFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isPaid(): bool
    {
        return $this->paid_date !== null;
    }

    /**
     * Amount still owed for this payment. Decimal columns are strings, so convert before the maths.
     */
    public function amountOutstanding(): float
    {
        return (float) $this->amount_due - (float) $this->amount_paid;
    }

    /**
     * Days between the due date and the payment date (0 if paid early or on time).
     * Only meaningful for paid payments.
     */
    public function daysLate(): int
    {
        if ($this->paid_date === null) {
            return 0;
        }

        return max(0, (int) $this->due_date->diffInDays($this->paid_date));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'paid_date' => 'date',
            'amount_due' => 'decimal:2',
            'amount_paid' => 'decimal:2',
        ];
    }
}
