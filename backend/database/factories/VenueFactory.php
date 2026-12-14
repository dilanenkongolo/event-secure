<?php

namespace Database\Factories;

use App\Models\Venue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Venue>
 */
class VenueFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Salle '.fake()->unique()->lastName(),
            'address' => fake()->streetAddress(),
            'city' => fake()->randomElement(['Kinshasa', 'Lubumbashi', 'Goma']),
            'capacity' => fake()->numberBetween(100, 5000),
        ];
    }
}
