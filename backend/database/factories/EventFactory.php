<?php

namespace Database\Factories;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\OrganizerProfile;
use App\Models\Plan;
use App\Models\Venue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startsAt = now()->addDays(fake()->numberBetween(7, 90))->setTime(18, 0)->toImmutable();

        return [
            'organizer_id' => OrganizerProfile::factory(),
            'venue_id' => Venue::factory(),
            'category_id' => EventCategory::factory(),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addHours(4),
            'doors_open_at' => $startsAt->subHour(),
            'status' => EventStatus::Draft,
            // Offres créées par la migration : Standard par défaut
            'plan_id' => fn () => Plan::byCode(Plan::STANDARD)->id,
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => ['status' => EventStatus::Published, 'published_at' => now()]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => ['status' => EventStatus::Cancelled, 'cancelled_at' => now()]);
    }
}
