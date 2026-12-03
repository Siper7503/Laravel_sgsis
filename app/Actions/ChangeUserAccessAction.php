<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ChangeUserAccessAction
{
    public function handle(User $actor, User $target, bool $isActive, string $reason): User
    {
        return DB::transaction(function () use ($actor, $target, $isActive, $reason): User {
            $lockedActor = User::query()
                ->whereKey($actor->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $lockedTarget = User::query()
                ->whereKey($target->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            Gate::forUser($lockedActor)->authorize('updateAccess', $lockedTarget);

            if (! $lockedActor->is_active) {
                abort(403);
            }

            if ($lockedTarget->is_active === $isActive) {
                return $lockedTarget;
            }

            $previousSessionVersion = $lockedTarget->session_version;
            $lockedTarget->forceFill([
                'is_active' => $isActive,
                'session_version' => $previousSessionVersion + 1,
                'remember_token' => Str::random(60),
            ])->save();
            $lockedTarget->tokens()->delete();
            $lockedTarget->accessEvents()->create([
                'actor_id' => $lockedActor->getKey(),
                'action' => $isActive ? 'reactivated' : 'suspended',
                'reason' => $reason,
                'changes' => [
                    'is_active' => ['from' => ! $isActive, 'to' => $isActive],
                    'session_version' => [
                        'from' => $previousSessionVersion,
                        'to' => $previousSessionVersion + 1,
                    ],
                ],
                'created_at' => now(),
            ]);

            return $lockedTarget->refresh();
        });
    }
}
