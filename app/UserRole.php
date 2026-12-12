<?php

namespace App;

enum UserRole: string
{
    case Superadmin = 'superadmin';
    case Admin = 'admin';
    case Agent = 'agent';
    case Usager = 'usager';

    public function requiresTwoFactorAuthentication(): bool
    {
        return in_array($this, [self::Superadmin, self::Admin], true);
    }

    public function dashboardRouteName(?UserFunction $organizationalFunction = null): ?string
    {
        return match ($this) {
            self::Superadmin => 'superadmin.dashboard',
            self::Admin => match ($organizationalFunction) {
                UserFunction::DirecteurDse => 'admin.dse.dashboard',
                UserFunction::DirecteurDgss => 'admin.dgss.dashboard',
                default => null,
            },
            self::Agent => match ($organizationalFunction) {
                UserFunction::Proviseur => 'agent.secondaire.dashboard',
                UserFunction::DirecteurEcole => 'agent.primaire.dashboard',
                default => null,
            },
            self::Usager => 'usager.dashboard',
        };
    }

    /** @return array<self> */
    public function creatableRoles(): array
    {
        return $this->manageableRoles();
    }

    /** @return array<self> */
    public function manageableRoles(): array
    {
        return match ($this) {
            self::Superadmin => [self::Admin, self::Agent, self::Usager],
            self::Admin => [self::Agent, self::Usager],
            self::Agent, self::Usager => [],
        };
    }

    /** @return array<UserFunction> */
    public function assignableFunctions(): array
    {
        return match ($this) {
            self::Admin => [UserFunction::DirecteurDse, UserFunction::DirecteurDgss],
            self::Agent => [UserFunction::Proviseur, UserFunction::DirecteurEcole],
            self::Superadmin, self::Usager => [],
        };
    }
}
