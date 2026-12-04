<?php

namespace Database\Factories;

use App\Models\TwoFactorRecoveryRequest;
use App\Models\User;
use App\TwoFactorRecoveryStatus;
use App\UserRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TwoFactorRecoveryRequest>
 */
class TwoFactorRecoveryRequestFactory extends Factory
{
    public function definition(): array
    {
        $email = fake()->unique()->safeEmail();
        $user = User::factory()->state([
            'email' => $email,
            'role' => UserRole::Admin,
            'email_verified_at' => now(),
        ])->withTwoFactor();

        return [
            'user_id' => $user,
            'account_email' => $email,
            'reason' => fake()->sentence(),
            'status' => TwoFactorRecoveryStatus::PendingReview,
            'expires_at' => now()->addDays(7),
        ];
    }
}
