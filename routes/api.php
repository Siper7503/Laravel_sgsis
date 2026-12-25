<?php

use App\Http\Controllers\Api\AccountRecoveryController;
use App\Http\Controllers\Api\AnnualReportController;
use App\Http\Controllers\Api\AnnualReportDeadlineController;
use App\Http\Controllers\Api\AnnualReportExportController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardSummaryController;
use App\Http\Controllers\Api\DiscussionController;
use App\Http\Controllers\Api\EtablissementAgentController;
use App\Http\Controllers\Api\EtablissementController;
use App\Http\Controllers\Api\EtablissementEventController;
use App\Http\Controllers\Api\EtablissementImportController;
use App\Http\Controllers\Api\FinalReportController;
use App\Http\Controllers\Api\StatisticsController;
use App\Http\Controllers\Api\TwoFactorRecoveryController;
use App\Http\Controllers\Api\UserController;
use App\Http\Middleware\EnsurePrivilegedUserHasTwoFactorEnabled;
use Illuminate\Support\Facades\Route;

Route::get('/test', function () {
    return response()->json([
        'success' => true,
        'message' => 'API SGSIS operationnelle',
    ]);
});

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:api-login');
Route::post('/two-factor-challenge', [AuthController::class, 'completeTwoFactorChallenge'])
    ->middleware('throttle:api-two-factor')
    ->name('api.two-factor-challenge');

Route::post('/account-recovery-requests', [AccountRecoveryController::class, 'store'])
    ->middleware('throttle:account-recovery')
    ->name('account-recovery.store');
Route::post('/two-factor-recovery-requests', [TwoFactorRecoveryController::class, 'store'])
    ->middleware('throttle:account-recovery')
    ->name('two-factor-recovery.store');
Route::get('/two-factor-recovery-requests/{twoFactorRecoveryRequest}/confirm', [TwoFactorRecoveryController::class, 'confirmPage'])
    ->middleware(['signed', 'throttle:account-recovery-contact'])
    ->name('two-factor-recovery.confirm');
Route::post('/two-factor-recovery-requests/{twoFactorRecoveryRequest}/confirm', [TwoFactorRecoveryController::class, 'confirm'])
    ->middleware(['signed', 'throttle:account-recovery-contact'])
    ->name('two-factor-recovery.complete');
Route::get('/account-recovery-requests/{accountRecoveryRequest}/verify-contact', [AccountRecoveryController::class, 'verifyContact'])
    ->middleware(['signed', 'throttle:account-recovery-contact'])
    ->name('account-recovery.verify-contact');
Route::post('/account-recovery-requests/{accountRecoveryRequest}/verify-contact', [AccountRecoveryController::class, 'confirmContact'])
    ->middleware(['signed', 'throttle:account-recovery-contact'])
    ->name('account-recovery.confirm-contact');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::middleware(['active', 'verified', EnsurePrivilegedUserHasTwoFactorEnabled::class])->group(function () {
        Route::get('/dashboard-summary', [DashboardSummaryController::class, 'index'])
            ->name('dashboard-summary.index');

        Route::get('/user', [AuthController::class, 'me']);

        Route::middleware('role:admin,agent')->group(function () {
            Route::get('/discussions', [DiscussionController::class, 'index']);
            Route::get('/discussion-participants', [DiscussionController::class, 'participants'])
                ->name('discussion-participants.index');
            Route::post('/discussions', [DiscussionController::class, 'store']);
            Route::get('/discussions/{discussion}', [DiscussionController::class, 'show']);
            Route::post('/discussions/{discussion}/messages', [DiscussionController::class, 'storeMessage']);
        });

        Route::middleware('role:superadmin,admin')->group(function () {
            Route::post('/etablissements/import', [EtablissementImportController::class, 'store'])
                ->middleware('throttle:10,1')
                ->name('etablissements.import');
            Route::get('/etablissement-events', [EtablissementEventController::class, 'index'])
                ->name('etablissement-events.index');
            Route::get('/users', [UserController::class, 'index'])
                ->name('users.index');
            Route::post('/users', [UserController::class, 'store']);
            Route::patch('/users/{user}/access', [UserController::class, 'updateAccess'])
                ->name('users.access.update');
            Route::get('/users/{user}/access-events', [UserController::class, 'accessEvents'])
                ->name('users.access-events.index');
            Route::get('/statistiques', [StatisticsController::class, 'index'])
                ->name('statistics.index');

            Route::post(
                '/etablissements/{etablissement}/agents/{agent}',
                [EtablissementAgentController::class, 'store'],
            )->name('etablissements.agents.store');

            Route::delete(
                '/etablissements/{etablissement}/agents/{agent}',
                [EtablissementAgentController::class, 'destroy'],
            )->name('etablissements.agents.destroy');
        });

        Route::middleware('role:superadmin')->group(function () {
            Route::get('/account-recovery-requests', [AccountRecoveryController::class, 'index'])
                ->name('account-recovery.index');
            Route::get('/two-factor-recovery-requests', [TwoFactorRecoveryController::class, 'index'])
                ->name('two-factor-recovery.index');
            Route::post('/two-factor-recovery-requests/{twoFactorRecoveryRequest}/review', [TwoFactorRecoveryController::class, 'review'])
                ->name('two-factor-recovery.review');
            Route::post('/account-recovery-requests/{accountRecoveryRequest}/review', [AccountRecoveryController::class, 'review'])
                ->name('account-recovery.review');
            Route::post('/account-recovery-requests/{accountRecoveryRequest}/cancel', [AccountRecoveryController::class, 'cancel'])
                ->middleware('throttle:account-recovery-contact')
                ->name('account-recovery.cancel');
            Route::post(
                '/account-recovery-requests/{accountRecoveryRequest}/resend-contact-verification',
                [AccountRecoveryController::class, 'resendContactVerification'],
            )->middleware('throttle:account-recovery-contact')
                ->name('account-recovery.resend-contact-verification');
        });

        Route::get('/etablissements/map', [EtablissementController::class, 'map'])
            ->name('etablissements.map');

        Route::get('/annual-report-deadlines/current', [AnnualReportDeadlineController::class, 'current'])
            ->middleware('role:superadmin,admin,agent')
            ->name('annual-report-deadlines.current');

        Route::apiResource('annual-report-deadlines', AnnualReportDeadlineController::class)
            ->only(['index', 'show', 'store', 'update'])
            ->parameters(['annual-report-deadlines' => 'annualReportDeadline']);

        Route::apiResource('etablissements', EtablissementController::class);

        Route::post(
            '/etablissements/{etablissement}/annual-reports',
            [AnnualReportController::class, 'store'],
        )->name('annual-reports.store');

        Route::apiResource('annual-reports', AnnualReportController::class)
            ->only(['index', 'show', 'update'])
            ->parameters(['annual-reports' => 'annualReport']);

        Route::get(
            '/annual-reports/{annualReport}/export/pdf',
            [AnnualReportExportController::class, 'pdf'],
        )->name('annual-reports.export.pdf');
        Route::get('/annual-reports/{annualReport}/export/word', [AnnualReportExportController::class, 'word'])
            ->name('annual-reports.export.word');
        Route::get('/annual-reports/{annualReport}/export/excel', [AnnualReportExportController::class, 'excel'])
            ->name('annual-reports.export.excel');

        Route::post(
            '/annual-reports/{annualReport}/submit',
            [AnnualReportController::class, 'submit'],
        )->name('annual-reports.submit');

        Route::post(
            '/annual-reports/{annualReport}/dse-review',
            [AnnualReportController::class, 'reviewByDse'],
        )->name('annual-reports.dse-review');

        Route::post(
            '/annual-reports/{annualReport}/dgss-review',
            [AnnualReportController::class, 'reviewByDgss'],
        )->name('annual-reports.dgss-review');

        Route::get(
            '/final-reports/current',
            [FinalReportController::class, 'current'],
        )->name('final-reports.current');

        Route::post(
            '/final-reports',
            [FinalReportController::class, 'store'],
        )->name('final-reports.store');

        Route::get(
            '/final-reports/{finalReport}',
            [FinalReportController::class, 'show'],
        )->name('final-reports.show');

        Route::put(
            '/final-reports/{finalReport}',
            [FinalReportController::class, 'update'],
        )->name('final-reports.update');

        Route::post(
            '/final-reports/{finalReport}/submit',
            [FinalReportController::class, 'submit'],
        )->name('final-reports.submit');

        Route::post(
            '/final-reports/{finalReport}/dgss-review',
            [FinalReportController::class, 'reviewByDgss'],
        )->name('final-reports.dgss-review');
    });
});
