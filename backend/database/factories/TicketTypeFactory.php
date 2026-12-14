<?php

namespace Database\Factories;

use App\Enums\Currency;
use App\Models\Event;
use App\Models\TicketType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TicketType>
 */
class TicketTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'name' => fake()->unique()->randomElement(['Standard', 'VIP', 'Premium', 'Étudiant', 'Carré or', 'Balcon']),
            'description' => null,
            'price' => 2_000_00, // 2 000 CDF en unités mineures
            'currency' => Currency::CDF,
            'quantity_total' => 100,
            'quantity_sold' => 0,
            'quantity_reserved' => 0,
            'max_per_order' => 10,
        ];
    }

    public function usd(int $cents = 25_00): static
    {
        return $this->state(fn () => ['currency' => Currency::USD, 'price' => $cents]);
    }

    public function sold(int $quantity): static
    {
        return $this->state(fn () => ['quantity_sold' => $quantity]);
    }
}
