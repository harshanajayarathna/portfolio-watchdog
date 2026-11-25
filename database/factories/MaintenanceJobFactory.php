<?php

namespace Database\Factories;

use App\Enums\MaintenanceCategory;
use App\Models\MaintenanceJob;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaintenanceJob>
 */
class MaintenanceJobFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'category' => MaintenanceCategory::Other,
            'description' => 'General repair',
            'reported_at' => now()->subDays(10)->toDateString(),
            'cost' => fake()->numberBetween(80, 600),
        ];
    }
}
