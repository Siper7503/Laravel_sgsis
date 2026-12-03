<?php

namespace Database\Factories;

use App\AccountRecoveryStatus;
use App\Models\AccountRecoveryRequest;
use App\Models\User;
use App\UserFunction;
use App\UserRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AccountRecoveryRequest>
 */
class AccountRecoveryRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $accountEmail = fake()->unique()->safeEmail();
        $user = User::factory()->state([
            'email' => $accountEmail,
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);

        return [
            'user_id' => $user,
            'requester_name' => fake()->name(),
            'account_email' => $accountEmail,
            'contact_email' => fake()->unique()->safeEmail(),
            'reason' => fake()->sentence(),
            'status' => AccountRecoveryStatus::PendingReview,
            'expires_at' => now()->addDays(7),
        ];
    }
}
