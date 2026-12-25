<?php

namespace App\Policies;

use App\FinalReportStatus;
use App\Models\FinalReport;
use App\Models\User;
use App\UserFunction;
use App\UserRole;

class FinalReportPolicy
{
    public function viewAny(User $user): bool
    {
        if ($user->role === UserRole::Superadmin) {
            return true;
        }

        return $user->role === UserRole::Admin
            && in_array($user->organizational_function, [UserFunction::DirecteurDse, UserFunction::DirecteurDgss], true);
    }

    public function view(User $user, FinalReport $finalReport): bool
    {
        if ($user->role === UserRole::Superadmin) {
            return true;
        }

        if ($user->role !== UserRole::Admin) {
            return false;
        }

        if ($user->organizational_function === UserFunction::DirecteurDse) {
            return true;
        }

        if ($user->organizational_function === UserFunction::DirecteurDgss) {
            return in_array($finalReport->status, FinalReportStatus::visibleToDgss(), true);
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $this->isDse($user);
    }

    public function update(User $user, FinalReport $finalReport): bool
    {
        return $this->isDse($user) && $finalReport->status->canBeEditedByDse();
    }

    public function submit(User $user, FinalReport $finalReport): bool
    {
        return $this->update($user, $finalReport);
    }

    public function reviewByDgss(User $user, FinalReport $finalReport): bool
    {
        return $user->role === UserRole::Admin
            && $user->organizational_function === UserFunction::DirecteurDgss
            && $finalReport->status->canBeReviewedByDgss();
    }

    private function isDse(User $user): bool
    {
        return $user->role === UserRole::Admin
            && $user->organizational_function === UserFunction::DirecteurDse;
    }
}
