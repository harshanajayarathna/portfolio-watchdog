<?php

namespace Database\Factories;

use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Defaults describe a healthy property: nothing due soon.
 *
 * @extends Factory<Property>
 */
class PropertyFactory extends Factory
{
    /**
     * Wellington-region suburbs and the city they belong to.
     *
     * @var array<string, string>
     */
    private const SUBURBS = [
        'Kelburn' => 'Wellington',
        'Newtown' => 'Wellington',
        'Karori' => 'Wellington',
        'Island Bay' => 'Wellington',
        'Miramar' => 'Wellington',
        'Johnsonville' => 'Wellington',
        'Petone' => 'Lower Hutt',
        'Titahi Bay' => 'Porirua',
        'Trentham' => 'Upper Hutt',
    ];

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $suburb = fake()->randomElement(array_keys(self::SUBURBS));

        return [
            'address' => fake()->numberBetween(1, 250).' '.fake()->lastName().' Street',
            'suburb' => $suburb,
            'city' => self::SUBURBS[$suburb],
            // Not fake()->name(): that sometimes adds prefixes/suffixes like "Dr." or "Sr.".
            'owner_name' => fake()->firstName().' '.fake()->lastName(),
            'owner_email' => fake()->unique()->safeEmail(),
            'healthy_homes_compliance_due' => now()->addMonths(fake()->numberBetween(4, 11))->toDateString(),
            'last_inspection_date' => now()->subMonths(1)->toDateString(),
            'next_inspection_due' => now()->addMonths(2)->toDateString(),
        ];
    }
}
