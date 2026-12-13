<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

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
