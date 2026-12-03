<?php

namespace App\Policies;

use App\Models\User;
use App\UserRole;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::Superadmin, UserRole::Admin], true);
    }

    public function updateAccess(User $actor, User $target): bool
    {
        return $actor->getKey() !== $target->getKey()
            && in_array($target->role, $actor->role->manageableRoles(), true);
    }

    public function viewAccessEvents(User $actor, User $target): bool
    {
        return $this->updateAccess($actor, $target);
    }
}
