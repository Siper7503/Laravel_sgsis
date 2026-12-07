<?php

namespace App\Http\Controllers\Api;

use App\AnnualReportStatus;
use App\AnnualReportType;
use App\EtablissementType;
use App\Http\Controllers\Controller;
use App\Models\AnnualReport;
use App\Models\Etablissement;
use App\Models\User;
use App\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * @phpstan-type ExamCategory 'CEP'|'BEPC'|'BAC'
 * @phpstan-type ExamRate array{admis: int, presentes: int, pourcentage_reussite: float|null}
 * @phpstan-type EstablishmentExamRates array{
 *     etablissement_id: int,
 *     code: string,
 *     nom: string,
 *     type: string,
 *     school_year: string,
 *     examens: array<ExamCategory, ExamRate>
 * }
 */
class StatisticsController extends Controller
{
    public function index(): JsonResponse
    {
        $establishmentsByType = Etablissement::query()
            ->selectRaw('type, COUNT(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');
        $reportsByStatus = AnnualReport::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $reportsByType = AnnualReport::query()
            ->selectRaw('report_type, COUNT(*) as total')
            ->groupBy('report_type')
            ->pluck('total', 'report_type');
        $reportsBySchoolYear = AnnualReport::query()
            ->selectRaw('school_year, COUNT(*) as total')
            ->groupBy('school_year')
            ->orderByDesc('school_year')
            ->pluck('total', 'school_year')
            ->map(fn (int|string $total, string $schoolYear): array => [
                'school_year' => $schoolYear,
                'total' => (int) $total,
            ])
            ->values();
        $usersByRole = User::query()
            ->selectRaw('role, COUNT(*) as total')
            ->groupBy('role')
            ->pluck('total', 'role');

        return response()->json([
            'data' => [
                'etablissements' => [
                    'total' => Etablissement::query()->count(),
                    'actifs' => Etablissement::query()->where('actif', true)->count(),
                    'inactifs' => Etablissement::query()->where('actif', false)->count(),
                    'geolocalises' => Etablissement::query()
                        ->whereNotNull('latitude')
                        ->whereNotNull('longitude')
                        ->count(),
                    'sans_coordonnees' => Etablissement::query()
                        ->where(fn ($query) => $query->whereNull('latitude')->orWhereNull('longitude'))
                        ->count(),
                    'par_type' => [
                        'primaire' => (int) ($establishmentsByType['primaire'] ?? 0),
                        'secondaire' => (int) ($establishmentsByType['secondaire'] ?? 0),
                    ],
                ],
                'rapports_annuels' => [
                    'total' => AnnualReport::query()->count(),
                    'par_statut' => collect(AnnualReportStatus::cases())
                        ->mapWithKeys(fn (AnnualReportStatus $status): array => [
                            $status->value => (int) ($reportsByStatus[$status->value] ?? 0),
                        ]),
                    'par_type' => collect(AnnualReportType::cases())
                        ->mapWithKeys(fn (AnnualReportType $type): array => [
                            $type->value => (int) ($reportsByType[$type->value] ?? 0),
                        ]),
                    'par_annee_scolaire' => $reportsBySchoolYear,
                    'taux_reussite_examens' => $this->examSuccessRates(),
                ],
                'utilisateurs' => [
                    'total' => User::query()->count(),
                    'par_role' => collect(UserRole::cases())
                        ->mapWithKeys(fn (UserRole $role): array => [
                            $role->value => (int) ($usersByRole[$role->value] ?? 0),
                        ]),
                ],
            ],
        ]);
    }

    /**
     * @return list<EstablishmentExamRates>
     */
    private function examSuccessRates(): array
    {
        /** @var array<string, EstablishmentExamRates> $ratesByEstablishmentAndYear
         */
        $ratesByEstablishmentAndYear = [];

        AnnualReport::query()
            ->select(['id', 'etablissement_id', 'school_year', 'data'])
            ->where('report_type', AnnualReportType::Sortie->value)
            ->whereIn('status', [
                AnnualReportStatus::SubmittedToDse->value,
                AnnualReportStatus::SubmittedToDgss->value,
                AnnualReportStatus::ReturnedToDse->value,
                AnnualReportStatus::Approved->value,
            ])
            ->with('etablissement:id,code,nom,type')
            ->orderByDesc('school_year')
            ->orderBy('etablissement_id')
            ->orderBy('id')
            ->lazy(200)
            ->each(function (AnnualReport $report) use (&$ratesByEstablishmentAndYear): void {
                $establishment = $report->etablissement;
                if ($establishment === null) {
                    return;
                }

                $key = $establishment->id.'|'.$report->school_year;
                if (! isset($ratesByEstablishmentAndYear[$key])) {
                    $ratesByEstablishmentAndYear[$key] = [
                        'etablissement_id' => $establishment->id,
                        'code' => $establishment->code,
                        'nom' => $establishment->nom,
                        'type' => $establishment->type->value,
                        'school_year' => $report->school_year,
                        'examens' => [
                            'CEP' => ['admis' => 0, 'presentes' => 0, 'pourcentage_reussite' => null],
                            'BEPC' => ['admis' => 0, 'presentes' => 0, 'pourcentage_reussite' => null],
                            'BAC' => ['admis' => 0, 'presentes' => 0, 'pourcentage_reussite' => null],
                        ],
                    ];
                }

                $examResults = $report->data['resultats_examens']['examens'] ?? [];
                if (! is_array($examResults)) {
                    return;
                }

                foreach ($examResults as $examResult) {
                    if (! is_array($examResult)) {
                        continue;
                    }

                    $examCategory = $this->examCategory($examResult['examen'] ?? null);
                    if ($examCategory === null) {
                        continue;
                    }

                    if (
                        ($examCategory === 'CEP' && $establishment->type !== EtablissementType::Primaire)
                        || ($examCategory !== 'CEP' && $establishment->type !== EtablissementType::Secondaire)
                    ) {
                        continue;
                    }

                    $currentExamRates = $ratesByEstablishmentAndYear[$key]['examens'][$examCategory];
                    $ratesByEstablishmentAndYear[$key]['examens'][$examCategory] = [
                        'admis' => $currentExamRates['admis']
                            + $this->candidateCount($examResult['admis'] ?? null),
                        'presentes' => $currentExamRates['presentes']
                            + $this->candidateCount($examResult['presentes'] ?? null),
                        'pourcentage_reussite' => $currentExamRates['pourcentage_reussite'],
                    ];
                }
            });

        foreach ($ratesByEstablishmentAndYear as &$establishmentRates) {
            foreach ($establishmentRates['examens'] as $examCategory => $examRates) {
                $presentes = $examRates['presentes'];
                $establishmentRates['examens'][$examCategory] = [
                    'admis' => $examRates['admis'],
                    'presentes' => $presentes,
                    'pourcentage_reussite' => $presentes > 0
                        ? round(($examRates['admis'] / $presentes) * 100, 1)
                        : null,
                ];
            }
        }
        unset($establishmentRates);

        return array_values($ratesByEstablishmentAndYear);
    }

    /**
     * @return 'CEP'|'BEPC'|'BAC'|null
     */
    private function examCategory(mixed $examName): ?string
    {
        if (! is_string($examName)) {
            return null;
        }

        $normalizedName = Str::ascii(mb_strtoupper(trim($examName)));
        $normalizedName = preg_replace('/[^A-Z0-9]/', '', $normalizedName) ?? '';

        if (
            str_starts_with($normalizedName, 'CEP')
            || str_starts_with($normalizedName, 'CERTIFICATETUDESPRIMAIRES')
        ) {
            return 'CEP';
        }

        if (
            str_starts_with($normalizedName, 'BEPC')
            || str_starts_with($normalizedName, 'BREVET')
        ) {
            return 'BEPC';
        }

        if (str_starts_with($normalizedName, 'BAC')) {
            return 'BAC';
        }

        return null;
    }

    private function candidateCount(mixed $counts): int
    {
        if (! is_array($counts)) {
            return 0;
        }

        return (int) ($counts['filles'] ?? 0) + (int) ($counts['garcons'] ?? 0);
    }
}
