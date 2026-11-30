<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'phone' => '2760'.fake()->unique()->numerify('#######'),
            'name' => fake()->firstName(),
            'language' => 'en',
            'state' => 'new',
            'last_inbound_at' => now(),
            'last_active_at' => now(),
        ];
    }

    /** The user's last message was longer ago than WhatsApp's 24-hour window. */
    public function outsideServiceWindow(): static
    {
        return $this->state(fn () => ['last_inbound_at' => now()->subHours(25)]);
    }
}
