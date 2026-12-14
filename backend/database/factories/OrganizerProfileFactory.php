<?php

namespace Database\Factories;

use App\Enums\OrganizerStatus;
use App\Models\OrganizerProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrganizerProfile>
 */
class OrganizerProfileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'company_name' => fake()->company(),
            'legal_id' => 'CD/KIN/RCCM/'.fake()->numerify('##-B-#####'),
            'phone' => '+243'.fake()->numerify('8########'),
            'status' => OrganizerStatus::Approved,
            'reviewed_at' => now(),
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => OrganizerStatus::Pending, 'reviewed_at' => null]);
    }
}
