<?php

namespace App\Http\Controllers\Api;

use App\AccountRecoveryStatus;
use App\AnnualReportType;
use App\Http\Controllers\Controller;
use App\Models\AccountRecoveryRequest;
use App\Models\AnnualReport;
use App\Models\Etablissement;
use App\Models\TwoFactorRecoveryRequest;
use App\Models\User;
use App\TwoFactorRecoveryStatus;
use App\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DashboardSummaryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', AnnualReport::class);

        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $establishmentsQuery = Etablissement::query();
        $annualReportsQuery = AnnualReport::query();

        if ($user->role === UserRole::Agent) {
            $establishmentsQuery->whereHas(
                'agents',
                static fn (Builder $agents): Builder => $agents->whereKey($user->getKey()),
            );
            $annualReportsQuery->whereHas(
                'etablissement.agents',
                static fn (Builder $agents): Builder => $agents->whereKey($user->getKey()),
            );
        }

        $reportsByType = (clone $annualReportsQuery)
            ->selectRaw('report_type, COUNT(*) as aggregate')
            ->groupBy('report_type')
            ->pluck('aggregate', 'report_type');

        $data = [
            'etablissements' => [
                'total' => (clone $establishmentsQuery)->count(),
                'actifs' => (clone $establishmentsQuery)->where('actif', true)->count(),
                'inactifs' => (clone $establishmentsQuery)->where('actif', false)->count(),
            ],
            'rapports_annuels' => [
                'total' => (clone $annualReportsQuery)->count(),
                'par_type' => [
                    AnnualReportType::Rentree->value => (int) ($reportsByType[AnnualReportType::Rentree->value] ?? 0),
                    AnnualReportType::Sortie->value => (int) ($reportsByType[AnnualReportType::Sortie->value] ?? 0),
                ],
            ],
        ];

        if (in_array($user->role, [UserRole::Superadmin, UserRole::Admin], true)) {
            $data['utilisateurs'] = [
                'total' => User::query()->count(),
                'actifs' => User::query()->where('is_active', true)->count(),
                'inactifs' => User::query()->where('is_active', false)->count(),
            ];
        }

        if ($user->role === UserRole::Superadmin) {
            $accountRecoveries = AccountRecoveryRequest::query()
                ->where('status', AccountRecoveryStatus::PendingReview->value)
                ->where('expires_at', '>', now())
                ->count();
            $twoFactorRecoveries = TwoFactorRecoveryRequest::query()
                ->where('status', TwoFactorRecoveryStatus::PendingReview->value)
                ->where('expires_at', '>', now())
                ->count();

            $data['recuperations'] = [
                'comptes' => $accountRecoveries,
                'double_authentification' => $twoFactorRecoveries,
                'total' => $accountRecoveries + $twoFactorRecoveries,
            ];
        }

        return response()->json(['data' => $data]);
    }
}
