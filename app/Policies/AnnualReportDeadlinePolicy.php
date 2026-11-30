<?php

namespace App\Policies;

use App\Models\AnnualReportDeadline;
use App\Models\User;
use App\UserRole;

class AnnualReportDeadlinePolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::Superadmin, UserRole::Admin, UserRole::Agent], true);
    }

    public function view(User $user, AnnualReportDeadline $annualReportDeadline): bool
    {
        if (in_array($user->role, [UserRole::Superadmin, UserRole::Admin], true)) {
            return true;
        }

        return $user->role === UserRole::Agent
            && $annualReportDeadline->is_active
            && in_array($annualReportDeadline->agent_function_scope, [
                'all_agents',
                $user->organizational_function?->value,
            ], true);
    }

    public function create(User $user): bool
    {
        return in_array($user->role, [UserRole::Superadmin, UserRole::Admin], true);
    }

    public function update(User $user, AnnualReportDeadline $annualReportDeadline): bool
    {
        return in_array($user->role, [UserRole::Superadmin, UserRole::Admin], true);
    }
}
