<?php

namespace Database\Factories;

use App\Enums\SignalStatus;
use App\Enums\SignalType;
use App\Models\Property;
use App\Models\Signal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Defaults describe a new, not-yet-reasoned "inspection overdue" signal.
 *
 * @extends Factory<Signal>
 */
class SignalFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => SignalType::InspectionDue,
            'property_id' => Property::factory(),
            'tenant_id' => null,
            'facts' => ['status' => 'overdue', 'days_overdue' => 21],
            'fingerprint' => 'test:'.fake()->unique()->uuid(),
            'status' => SignalStatus::New,
            'detected_at' => now(),
        ];
    }
}
