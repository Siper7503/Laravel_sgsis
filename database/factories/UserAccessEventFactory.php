<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserAccessEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserAccessEvent>
 */
class UserAccessEventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'actor_id' => User::factory(),
            'action' => 'suspended',
            'reason' => fake()->sentence(),
            'changes' => [
                'is_active' => ['from' => true, 'to' => false],
            ],
            'created_at' => now(),
        ];
    }
}
