<?php

use App\Http\Controllers\Auth\EmailTwoFactorChallengeController;
use App\Models\AnnualReport;
use App\Models\Etablissement;
use App\Models\FinalReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware('guest')->prefix('two-factor-challenge/email')->name('two-factor.email.')->group(function () {
    Route::post('/send', [EmailTwoFactorChallengeController::class, 'send'])
        ->middleware('throttle:two-factor-email-send')
        ->name('send');

    Route::post('/verify', [EmailTwoFactorChallengeController::class, 'verify'])
        ->middleware('throttle:two-factor')
        ->name('verify');
});

Route::middleware(['auth', 'active', 'verified', 'auth.session'])->group(function () {
    $redirectToDashboard = static function (Request $request) {
        $dashboardRoute = $request->user()->role->dashboardRouteName(
            $request->user()->organizational_function,
        );

        abort_if($dashboardRoute === null, 403);

        return to_route($dashboardRoute);
    };

    Route::get('dashboard', $redirectToDashboard)->name('dashboard');

    Route::inertia('superadmin/dashboard', 'superadmin/dashboard')
        ->middleware('role:superadmin')
        ->name('superadmin.dashboard');

    Route::inertia('admin/dse/dashboard', 'admin/dse/dashboard')
        ->middleware(['role:admin', 'function:directeur_dse'])
        ->name('admin.dse.dashboard');

    Route::inertia('admin/dgss/dashboard', 'admin/dgss/dashboard')
        ->middleware(['role:admin', 'function:directeur_dgss'])
        ->name('admin.dgss.dashboard');

    Route::get('admin/dashboard', $redirectToDashboard)
        ->middleware('role:superadmin,admin')
        ->name('admin.dashboard');

    Route::inertia('admin/users', 'admin/users/index')
        ->middleware('role:superadmin,admin')
        ->name('admin.users.index');

    Route::inertia('admin/statistics', 'admin/statistics/index')
        ->middleware('role:superadmin,admin')
        ->name('admin.statistics.index');

    Route::inertia('rapports-annuels', 'annual-reports/index')
        ->middleware('can:viewAny,'.AnnualReport::class)
        ->name('annual-reports.page');

    Route::inertia('rapport-final', 'final-report/index')
        ->middleware('can:viewAny,'.FinalReport::class)
        ->name('final-report.page');

    Route::inertia('cartographie', 'cartographie/index')
        ->middleware('can:viewMap,'.Etablissement::class)
        ->name('cartographie.index');

    Route::inertia('discussions', 'discussions/index')
        ->middleware('role:admin,agent')
        ->name('discussions.index');

    Route::inertia('superadmin/access-recovery', 'superadmin/access-recovery/index')
        ->middleware('role:superadmin')
        ->name('superadmin.access-recovery.index');

    Route::inertia('agent/secondaire/dashboard', 'agent/secondaire/dashboard')
        ->middleware(['role:agent', 'function:proviseur'])
        ->name('agent.secondaire.dashboard');

    Route::inertia('agent/primaire/dashboard', 'agent/primaire/dashboard')
        ->middleware(['role:agent', 'function:directeur_ecole'])
        ->name('agent.primaire.dashboard');

    Route::get('agent/dashboard', $redirectToDashboard)
        ->middleware('role:agent')
        ->name('agent.dashboard');

    Route::inertia('admin/etablissements', 'etablissements/index')
        ->middleware('role:superadmin,admin')
        ->name('admin.etablissements.index');

    Route::inertia('usager/dashboard', 'dashboard')
        ->middleware('role:usager')
        ->name('usager.dashboard');
});

require __DIR__.'/settings.php';
