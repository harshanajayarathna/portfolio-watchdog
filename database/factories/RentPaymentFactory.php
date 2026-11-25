<?php

namespace Database\Factories;

use App\Models\RentPayment;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Defaults describe rent paid in full on the due date.
 *
 * @extends Factory<RentPayment>
 */
class RentPaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $dueDate = now()->subWeek()->toDateString();

        return [
            'tenant_id' => Tenant::factory(),
            'due_date' => $dueDate,
            'amount_due' => 650,
            'paid_date' => $dueDate,
            'amount_paid' => 650,
        ];
    }

    /**
     * Not paid yet.
     */
    public function unpaid(): static
    {
        return $this->state(fn (array $attributes) => [
            'paid_date' => null,
            'amount_paid' => 0,
        ]);
    }
}
