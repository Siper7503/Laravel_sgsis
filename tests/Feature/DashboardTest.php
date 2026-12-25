<?php

namespace Tests\Feature;

use App\Models\User;
use App\UserFunction;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_users_are_redirected_to_the_dashboard_for_their_role_and_function(): void
    {
        $profiles = [
            [UserRole::Superadmin, null, 'superadmin.dashboard'],
            [UserRole::Admin, UserFunction::DirecteurDse, 'admin.dse.dashboard'],
            [UserRole::Admin, UserFunction::DirecteurDgss, 'admin.dgss.dashboard'],
            [UserRole::Agent, UserFunction::Proviseur, 'agent.secondaire.dashboard'],
            [UserRole::Agent, UserFunction::DirecteurEcole, 'agent.primaire.dashboard'],
            [UserRole::Usager, null, 'usager.dashboard'],
        ];

        foreach ($profiles as [$role, $organizationalFunction, $routeName]) {
            $user = $this->createDashboardUser($role, $organizationalFunction);

            $this->actingAs($user)
                ->get(route('dashboard'))
                ->assertRedirectToRoute($routeName);
        }
    }

    public function test_each_profile_can_open_its_dedicated_dashboard(): void
    {
        $profiles = [
            [UserRole::Superadmin, null, 'superadmin.dashboard', 'superadmin/dashboard'],
            [UserRole::Admin, UserFunction::DirecteurDse, 'admin.dse.dashboard', 'admin/dse/dashboard'],
            [UserRole::Admin, UserFunction::DirecteurDgss, 'admin.dgss.dashboard', 'admin/dgss/dashboard'],
            [UserRole::Agent, UserFunction::Proviseur, 'agent.secondaire.dashboard', 'agent/secondaire/dashboard'],
            [UserRole::Agent, UserFunction::DirecteurEcole, 'agent.primaire.dashboard', 'agent/primaire/dashboard'],
            [UserRole::Usager, null, 'usager.dashboard', 'dashboard'],
        ];

        foreach ($profiles as [$role, $organizationalFunction, $routeName, $component]) {
            $user = $this->createDashboardUser($role, $organizationalFunction);

            $this->actingAs($user)
                ->get(route($routeName))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component($component),
                );
        }
    }

    public function test_admin_and_superadmin_can_open_the_statistics_page(): void
    {
        $users = [
            $this->createDashboardUser(UserRole::Superadmin),
            $this->createDashboardUser(UserRole::Admin, UserFunction::DirecteurDse),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)
                ->get(route('admin.statistics.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('admin/statistics/index'),
                );
        }
    }

    public function test_superadmin_can_open_the_access_recovery_page(): void
    {
        $superadmin = $this->createDashboardUser(UserRole::Superadmin);

        $this->actingAs($superadmin)
            ->get(route('superadmin.access-recovery.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('superadmin/access-recovery/index'),
            );
    }

    public function test_all_profiles_can_open_the_cartography_page(): void
    {
        $profiles = [
            [UserRole::Superadmin, null],
            [UserRole::Admin, UserFunction::DirecteurDse],
            [UserRole::Admin, UserFunction::DirecteurDgss],
            [UserRole::Agent, UserFunction::Proviseur],
            [UserRole::Agent, UserFunction::DirecteurEcole],
            [UserRole::Usager, null],
        ];

        foreach ($profiles as [$role, $organizationalFunction]) {
            $user = $this->createDashboardUser($role, $organizationalFunction);

            $this->actingAs($user)
                ->get(route('cartographie.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('cartographie/index'),
                );
        }
    }

    public function test_admin_cannot_open_the_access_recovery_page(): void
    {
        $admin = $this->createDashboardUser(UserRole::Admin, UserFunction::DirecteurDse);

        $this->actingAs($admin)
            ->get(route('superadmin.access-recovery.index'))
            ->assertForbidden();
    }

    public function test_superadmin_admin_and_agent_can_open_the_annual_reports_page(): void
    {
        $users = [
            $this->createDashboardUser(UserRole::Superadmin),
            $this->createDashboardUser(UserRole::Admin, UserFunction::DirecteurDse),
            $this->createDashboardUser(UserRole::Agent, UserFunction::Proviseur),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)
                ->get(route('annual-reports.page'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('annual-reports/index'),
                );
        }
    }

    public function test_usager_cannot_open_the_annual_reports_page(): void
    {
        $usager = $this->createDashboardUser(UserRole::Usager);

        $this->actingAs($usager)
            ->get(route('annual-reports.page'))
            ->assertForbidden();
    }

    public function test_dse_dgss_and_superadmin_can_open_the_final_report_page(): void
    {
        $users = [
            $this->createDashboardUser(UserRole::Superadmin),
            $this->createDashboardUser(UserRole::Admin, UserFunction::DirecteurDse),
            $this->createDashboardUser(UserRole::Admin, UserFunction::DirecteurDgss),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)
                ->get(route('final-report.page'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('final-report/index'),
                );
        }
    }

    public function test_agents_and_usagers_cannot_open_the_final_report_page(): void
    {
        $users = [
            $this->createDashboardUser(UserRole::Agent, UserFunction::Proviseur),
            $this->createDashboardUser(UserRole::Agent, UserFunction::DirecteurEcole),
            $this->createDashboardUser(UserRole::Usager),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)
                ->get(route('final-report.page'))
                ->assertForbidden();
        }
    }

    public function test_admin_and_agent_can_open_the_discussions_page(): void
    {
        $users = [
            $this->createDashboardUser(UserRole::Admin, UserFunction::DirecteurDse),
            $this->createDashboardUser(UserRole::Agent, UserFunction::Proviseur),
            $this->createDashboardUser(UserRole::Agent, UserFunction::DirecteurEcole),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)
                ->get(route('discussions.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('discussions/index'),
                );
        }
    }

    public function test_superadmin_and_usager_cannot_open_the_discussions_page(): void
    {
        $users = [
            $this->createDashboardUser(UserRole::Superadmin),
            $this->createDashboardUser(UserRole::Usager),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)
                ->get(route('discussions.index'))
                ->assertForbidden();
        }
    }

    public function test_users_cannot_open_another_role_or_function_dashboard(): void
    {
        $dseAdmin = $this->createDashboardUser(UserRole::Admin, UserFunction::DirecteurDse);
        $proviseur = $this->createDashboardUser(UserRole::Agent, UserFunction::Proviseur);
        $usager = $this->createDashboardUser(UserRole::Usager);

        $this->actingAs($dseAdmin)
            ->get(route('admin.dgss.dashboard'))
            ->assertForbidden();

        $this->actingAs($proviseur)
            ->get(route('agent.primaire.dashboard'))
            ->assertForbidden();

        $this->actingAs($usager)
            ->get(route('superadmin.dashboard'))
            ->assertForbidden();
    }

    public function test_users_without_a_required_organizational_function_are_denied(): void
    {
        $admin = $this->createDashboardUser(UserRole::Admin);
        $agent = $this->createDashboardUser(UserRole::Agent);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertForbidden();

        $this->actingAs($agent)
            ->get(route('agent.secondaire.dashboard'))
            ->assertForbidden();
    }

    public function test_legacy_dashboard_urls_redirect_to_profile_specific_dashboards(): void
    {
        $admin = $this->createDashboardUser(UserRole::Admin, UserFunction::DirecteurDse);
        $agent = $this->createDashboardUser(UserRole::Agent, UserFunction::DirecteurEcole);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertRedirectToRoute('admin.dse.dashboard');

        $this->actingAs($agent)
            ->get(route('agent.dashboard'))
            ->assertRedirectToRoute('agent.primaire.dashboard');
    }

    public function test_inactive_accounts_cannot_open_the_dashboard(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertForbidden();
    }

    public function test_unverified_accounts_are_sent_to_email_verification(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('verification.notice'));
    }

    private function createDashboardUser(
        UserRole $role,
        ?UserFunction $organizationalFunction = null,
    ): User {
        $factory = User::factory();

        if ($role->requiresTwoFactorAuthentication()) {
            $factory = $factory->withTwoFactor();
        }

        return $factory->create([
            'role' => $role,
            'organizational_function' => $organizationalFunction,
        ]);
    }
}
