<?php

namespace Database\Factories;

use App\Models\Property;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Defaults describe a tenant mid-way through a 12-month lease.
 *
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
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
            // Not fake()->name(): that sometimes adds prefixes/suffixes like "Dr." or "Sr.".
            'name' => fake()->firstName().' '.fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => self::nzMobile(),
            'lease_start' => now()->subMonths(6)->toDateString(),
            'lease_end' => now()->addMonths(6)->toDateString(),
            'renewal_offered_at' => null,
            'weekly_rent' => fake()->randomElement([550, 595, 620, 680, 725, 780]),
        ];
    }

    /**
     * NZ mobile format, e.g. "021 000 0000".
     */
    public static function nzMobile(): string
    {
        return fake()->randomElement(['021', '022', '027']).' '.fake()->numerify('### ####');
    }
}
