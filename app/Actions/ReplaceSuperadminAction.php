<?php

namespace App\Actions;

use App\Models\User;
use App\UserRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ReplaceSuperadminAction
{
    public function handle(User $existingSuperadmin, string $name, string $email, string $password): User
    {
        return DB::transaction(function () use ($existingSuperadmin, $name, $email, $password): User {
            $lockedExistingSuperadmin = User::query()
                ->whereKey($existingSuperadmin->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedExistingSuperadmin->role !== UserRole::Superadmin) {
                throw new ConflictHttpException('The selected account is no longer a superadmin.');
            }

            if (User::query()->whereRaw('LOWER(email) = ?', [Str::lower($email)])->exists()) {
                throw new ConflictHttpException('The replacement email address is already in use.');
            }

            $previousSessionVersion = $lockedExistingSuperadmin->session_version;
            $previousIsActive = $lockedExistingSuperadmin->is_active;
            $lockedExistingSuperadmin->forceFill([
                'role' => UserRole::Usager,
                'organizational_function' => null,
                'is_active' => false,
                'password' => Str::random(64),
                'session_version' => $previousSessionVersion + 1,
                'remember_token' => Str::random(60),
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ])->save();
            $lockedExistingSuperadmin->passkeys()->delete();
            $lockedExistingSuperadmin->tokens()->delete();
            $lockedExistingSuperadmin->accessEvents()->create([
                'actor_id' => $lockedExistingSuperadmin->getKey(),
                'action' => 'superadmin_replaced',
                'reason' => 'The provisional Superadmin account was retired during Superadmin replacement.',
                'changes' => [
                    'role' => [
                        'from' => UserRole::Superadmin->value,
                        'to' => UserRole::Usager->value,
                    ],
                    'is_active' => ['from' => $previousIsActive, 'to' => false],
                    'session_version' => [
                        'from' => $previousSessionVersion,
                        'to' => $previousSessionVersion + 1,
                    ],
                ],
                'created_at' => now(),
            ]);

            $replacementSuperadmin = new User;
            $replacementSuperadmin->forceFill([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'role' => UserRole::Superadmin,
                'is_active' => true,
            ])->save();

            return $replacementSuperadmin;
        });
    }
}
