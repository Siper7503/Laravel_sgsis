import { useCallback, useEffect, useState } from 'react';
import { useHttp } from '@inertiajs/react';
import { Building2, FileText, RefreshCw, UsersRound } from 'lucide-react';
import { index as statisticsIndex } from '@/actions/App/Http/Controllers/Api/StatisticsController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';

type NationalExam = 'CEP' | 'BEPC' | 'BAC';

type SchoolExamRate = {
    admis: number;
    presentes: number;
    pourcentage_reussite: number | null;
};

type EstablishmentExamRates = {
    etablissement_id: number;
    code: string;
    nom: string;
    type: 'primaire' | 'secondaire';
    school_year: string;
    examens: Record<NationalExam, SchoolExamRate>;
};

type ReportStatus =
    | 'draft'
    | 'submitted_to_dse'
    | 'returned_to_agent'
    | 'submitted_to_dgss'
    | 'returned_to_dse'
    | 'approved';

type Statistics = {
    etablissements: {
        total: number;
        actifs: number;
        inactifs: number;
        geolocalises: number;
        sans_coordonnees: number;
        par_type: { primaire: number; secondaire: number };
    };
    rapports_annuels: {
        total: number;
        par_statut: Record<ReportStatus, number>;
        par_type: { rentree: number; sortie: number };
        par_annee_scolaire: { school_year: string; total: number }[];
        taux_reussite_examens: EstablishmentExamRates[];
    };
    utilisateurs: {
        total: number;
        par_role: {
            superadmin: number;
            admin: number;
            agent: number;
            usager: number;
        };
    };
};

type StatisticsResponse = { data: Statistics };

const numberFormat = new Intl.NumberFormat('fr-FR');
const percentageFormat = new Intl.NumberFormat('fr-FR', {
    maximumFractionDigits: 1,
    minimumFractionDigits: 1,
});

const nationalExamLabels: Record<NationalExam, string> = {
    CEP: 'CEP',
    BEPC: 'BEPC',
    BAC: 'BAC',
};

const reportStatusLabels: Record<ReportStatus, string> = {
    draft: 'Brouillons',
    submitted_to_dse: 'Transmis à la DSE',
    returned_to_agent: 'À corriger par l’établissement',
    submitted_to_dgss: 'Transmis à la DGSS',
    returned_to_dse: 'Retournés à la DSE',
    approved: 'Validés',
};

const userRoleLabels = {
    superadmin: 'Superadmins',
    admin: 'Administrateurs',
    agent: 'Agents',
    usager: 'Usagers',
};

function NumberValue({ value }: { value: number }) {
    return <>{numberFormat.format(value)}</>;
}

export function StatisticsOverview() {
    const [error, setError] = useState('');
    const [selectedExam, setSelectedExam] = useState<NationalExam>('CEP');
    const [selectedSchoolYear, setSelectedSchoolYear] = useState('latest');
    const [establishmentSearch, setEstablishmentSearch] = useState('');
    const request = useHttp<Record<string, never>, StatisticsResponse>({});

    const loadStatistics = useCallback(async () => {
        setError('');
        await request.get(statisticsIndex.url(), {
            onHttpException: () =>
                setError('Les statistiques ne peuvent pas être chargées.'),
            onNetworkError: () =>
                setError(
                    'Connexion impossible. Réessaie dans quelques instants.',
                ),
        });
    }, [request.get]);

    useEffect(() => {
        void loadStatistics();
    }, [loadStatistics]);

    const statistics = request.response?.data;
    const examRates = statistics?.rapports_annuels.taux_reussite_examens ?? [];
    const schoolYears = [...new Set(examRates.map((row) => row.school_year))];
    const activeSchoolYear =
        selectedSchoolYear === 'latest'
            ? (schoolYears[0] ?? '')
            : selectedSchoolYear;
    const visibleExamRates = examRates
        .filter(
            (row) =>
                selectedSchoolYear === 'all' ||
                row.school_year === activeSchoolYear,
        )
        .filter((row) => {
            const search = establishmentSearch
                .trim()
                .toLocaleLowerCase('fr-FR');

            return (
                search === '' ||
                row.nom.toLocaleLowerCase('fr-FR').includes(search) ||
                row.code.toLocaleLowerCase('fr-FR').includes(search)
            );
        })
        .sort((first, second) => {
            const firstRate = first.examens[selectedExam].pourcentage_reussite;
            const secondRate =
                second.examens[selectedExam].pourcentage_reussite;

            return (secondRate ?? -1) - (firstRate ?? -1);
        });

    return (
        <section id="statistics" className="flex flex-col gap-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="text-xl font-semibold">Statistiques</h2>
                    <p className="text-sm text-muted-foreground">
                        Vue d’ensemble des établissements, rapports annuels et
                        comptes.
                    </p>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => void loadStatistics()}
                    disabled={request.processing}
                >
                    <RefreshCw /> Actualiser
                </Button>
            </div>

            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}

            {request.processing && !statistics ? (
                <div
                    className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
                    aria-label="Chargement des statistiques"
                >
                    {Array.from({ length: 3 }, (_, index) => (
                        <Card key={index} className="animate-pulse">
                            <CardContent className="flex flex-col gap-3 pt-6">
                                <div className="h-4 w-32 rounded bg-muted" />
                                <div className="h-8 w-20 rounded bg-muted" />
                            </CardContent>
                        </Card>
                    ))}
                </div>
            ) : statistics ? (
                <div className="grid gap-4 xl:grid-cols-3">
                    <Card>
                        <CardHeader className="flex flex-row items-start justify-between gap-3">
                            <div className="flex flex-col gap-1.5">
                                <CardTitle>Établissements</CardTitle>
                                <CardDescription>
                                    {numberFormat.format(
                                        statistics.etablissements.actifs,
                                    )}{' '}
                                    actifs ·{' '}
                                    {numberFormat.format(
                                        statistics.etablissements.inactifs,
                                    )}{' '}
                                    inactifs
                                </CardDescription>
                            </div>
                            <Building2 className="size-5 text-muted-foreground" />
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4">
                            <p className="text-3xl font-semibold">
                                <NumberValue
                                    value={statistics.etablissements.total}
                                />
                            </p>
                            <div className="flex flex-wrap gap-2">
                                <Badge variant="secondary">
                                    Primaire{' '}
                                    {numberFormat.format(
                                        statistics.etablissements.par_type
                                            .primaire,
                                    )}
                                </Badge>
                                <Badge variant="secondary">
                                    Secondaire{' '}
                                    {numberFormat.format(
                                        statistics.etablissements.par_type
                                            .secondaire,
                                    )}
                                </Badge>
                                <Badge variant="outline">
                                    Géolocalisés{' '}
                                    {numberFormat.format(
                                        statistics.etablissements.geolocalises,
                                    )}
                                </Badge>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-start justify-between gap-3">
                            <div className="flex flex-col gap-1.5">
                                <CardTitle>Rapports annuels</CardTitle>
                                <CardDescription>
                                    Rentrée et sortie, tous statuts confondus
                                </CardDescription>
                            </div>
                            <FileText className="size-5 text-muted-foreground" />
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4">
                            <p className="text-3xl font-semibold">
                                <NumberValue
                                    value={statistics.rapports_annuels.total}
                                />
                            </p>
                            <div className="flex flex-wrap gap-2">
                                <Badge variant="secondary">
                                    Rentrée{' '}
                                    {numberFormat.format(
                                        statistics.rapports_annuels.par_type
                                            .rentree,
                                    )}
                                </Badge>
                                <Badge variant="secondary">
                                    Sortie{' '}
                                    {numberFormat.format(
                                        statistics.rapports_annuels.par_type
                                            .sortie,
                                    )}
                                </Badge>
                            </div>
                            <div className="flex flex-col gap-2">
                                {Object.entries(
                                    statistics.rapports_annuels.par_statut,
                                ).map(([status, total]) => (
                                    <div
                                        key={status}
                                        className="flex items-center justify-between gap-3 text-sm"
                                    >
                                        <span className="text-muted-foreground">
                                            {
                                                reportStatusLabels[
                                                    status as ReportStatus
                                                ]
                                            }
                                        </span>
                                        <span className="font-medium">
                                            {numberFormat.format(total)}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-start justify-between gap-3">
                            <div className="flex flex-col gap-1.5">
                                <CardTitle>Utilisateurs</CardTitle>
                                <CardDescription>
                                    Comptes enregistrés dans SGSIS
                                </CardDescription>
                            </div>
                            <UsersRound className="size-5 text-muted-foreground" />
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4">
                            <p className="text-3xl font-semibold">
                                <NumberValue
                                    value={statistics.utilisateurs.total}
                                />
                            </p>
                            <div className="flex flex-col gap-2">
                                {Object.entries(userRoleLabels).map(
                                    ([role, label]) => (
                                        <div
                                            key={role}
                                            className="flex items-center justify-between gap-3 text-sm"
                                        >
                                            <span className="text-muted-foreground">
                                                {label}
                                            </span>
                                            <span className="font-medium">
                                                {numberFormat.format(
                                                    statistics.utilisateurs
                                                        .par_role[
                                                        role as keyof typeof userRoleLabels
                                                    ],
                                                )}
                                            </span>
                                        </div>
                                    ),
                                )}
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="xl:col-span-3">
                        <CardHeader>
                            <CardTitle>Rapports par année scolaire</CardTitle>
                            <CardDescription>
                                Nombre de rapports de rentrée et de sortie par
                                année.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {statistics.rapports_annuels.par_annee_scolaire
                                .length ? (
                                <div className="flex flex-col gap-4">
                                    {statistics.rapports_annuels.par_annee_scolaire.map(
                                        ({ school_year, total }) => {
                                            const maximum = Math.max(
                                                ...statistics.rapports_annuels.par_annee_scolaire.map(
                                                    (item) => item.total,
                                                ),
                                                1,
                                            );

                                            return (
                                                <div
                                                    key={school_year}
                                                    className="grid gap-2 sm:grid-cols-[7rem_1fr_3rem] sm:items-center"
                                                >
                                                    <span className="text-sm font-medium">
                                                        {school_year}
                                                    </span>
                                                    <div
                                                        className="h-2 overflow-hidden rounded-full bg-muted"
                                                        role="meter"
                                                        aria-label={`Rapports ${school_year}`}
                                                        aria-valuemin={0}
                                                        aria-valuemax={maximum}
                                                        aria-valuenow={total}
                                                    >
                                                        <div
                                                            className="h-full rounded-full bg-primary"
                                                            style={{
                                                                width: `${(total / maximum) * 100}%`,
                                                            }}
                                                        />
                                                    </div>
                                                    <span className="text-sm text-muted-foreground sm:text-right">
                                                        {numberFormat.format(
                                                            total,
                                                        )}
                                                    </span>
                                                </div>
                                            );
                                        },
                                    )}
                                </div>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Aucun rapport annuel enregistré.
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="xl:col-span-3">
                        <CardHeader>
                            <CardTitle>
                                Taux de réussite aux examens nationaux
                            </CardTitle>
                            <CardDescription>
                                Pour chaque établissement, admis ÷ candidats
                                présents × 100, calculé à partir des rapports de
                                sortie transmis.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-5">
                            <div className="grid gap-3 sm:grid-cols-3">
                                <div className="flex flex-col gap-2">
                                    <label
                                        htmlFor="statistics-exam-filter"
                                        className="text-sm font-medium"
                                    >
                                        Examen
                                    </label>
                                    <select
                                        id="statistics-exam-filter"
                                        className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                                        value={selectedExam}
                                        onChange={(event) =>
                                            setSelectedExam(
                                                event.target
                                                    .value as NationalExam,
                                            )
                                        }
                                    >
                                        {Object.entries(nationalExamLabels).map(
                                            ([exam, label]) => (
                                                <option key={exam} value={exam}>
                                                    {label}
                                                </option>
                                            ),
                                        )}
                                    </select>
                                </div>
                                <div className="flex flex-col gap-2">
                                    <label
                                        htmlFor="statistics-school-year-filter"
                                        className="text-sm font-medium"
                                    >
                                        Année scolaire
                                    </label>
                                    <select
                                        id="statistics-school-year-filter"
                                        className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                                        value={selectedSchoolYear}
                                        onChange={(event) =>
                                            setSelectedSchoolYear(
                                                event.target.value,
                                            )
                                        }
                                    >
                                        <option value="latest">
                                            Dernière année
                                            {schoolYears[0]
                                                ? ` (${schoolYears[0]})`
                                                : ''}
                                        </option>
                                        <option value="all">
                                            Toutes les années
                                        </option>
                                        {schoolYears.map((schoolYear) => (
                                            <option
                                                key={schoolYear}
                                                value={schoolYear}
                                            >
                                                {schoolYear}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div className="flex flex-col gap-2">
                                    <label
                                        htmlFor="statistics-establishment-search"
                                        className="text-sm font-medium"
                                    >
                                        Établissement
                                    </label>
                                    <Input
                                        id="statistics-establishment-search"
                                        value={establishmentSearch}
                                        onChange={(event) =>
                                            setEstablishmentSearch(
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Rechercher par nom ou code"
                                    />
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground">
                                <span>
                                    {visibleExamRates.length} établissement(s)
                                    affiché(s)
                                </span>
                                <span>
                                    {selectedExam} ·{' '}
                                    {selectedSchoolYear === 'all'
                                        ? 'toutes les années'
                                        : activeSchoolYear ||
                                          'aucune année disponible'}
                                </span>
                            </div>

                            {visibleExamRates.length > 0 ? (
                                <div className="max-h-[32rem] overflow-y-auto rounded-md border p-3 sm:p-4">
                                    <div className="flex flex-col gap-4">
                                        {visibleExamRates.map((row) => {
                                            const result =
                                                row.examens[selectedExam];
                                            const rate =
                                                result.pourcentage_reussite;
                                            const establishmentTypeLabel =
                                                row.type === 'primaire'
                                                    ? 'Primaire'
                                                    : 'Secondaire';

                                            return (
                                                <div
                                                    key={`${row.etablissement_id}-${row.school_year}`}
                                                    className="grid gap-2 sm:grid-cols-[minmax(10rem,1.2fr)_2fr_5rem] sm:items-center"
                                                >
                                                    <div className="min-w-0">
                                                        <p className="truncate text-sm font-medium">
                                                            {row.nom}
                                                        </p>
                                                        <p className="text-xs text-muted-foreground">
                                                            {row.code} ·{' '}
                                                            {
                                                                establishmentTypeLabel
                                                            }
                                                            {selectedSchoolYear ===
                                                            'all'
                                                                ? ` · ${row.school_year}`
                                                                : ''}
                                                        </p>
                                                    </div>
                                                    {rate === null ? (
                                                        <p className="text-sm text-muted-foreground">
                                                            Aucun candidat
                                                            présent renseigné
                                                        </p>
                                                    ) : (
                                                        <div
                                                            className="h-3 overflow-hidden rounded-full bg-muted"
                                                            role="meter"
                                                            aria-label={`Taux de réussite ${selectedExam} — ${row.nom}`}
                                                            aria-valuemin={0}
                                                            aria-valuemax={100}
                                                            aria-valuenow={rate}
                                                        >
                                                            <div
                                                                className="h-full rounded-full bg-primary"
                                                                style={{
                                                                    width: `${rate}%`,
                                                                }}
                                                            />
                                                        </div>
                                                    )}
                                                    <div className="text-sm sm:text-right">
                                                        <p className="font-semibold">
                                                            {rate === null
                                                                ? '—'
                                                                : `${percentageFormat.format(rate)}%`}
                                                        </p>
                                                        <p className="text-xs text-muted-foreground">
                                                            {numberFormat.format(
                                                                result.admis,
                                                            )}{' '}
                                                            /{' '}
                                                            {numberFormat.format(
                                                                result.presentes,
                                                            )}
                                                        </p>
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>
                            ) : (
                                <p className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground">
                                    Aucun rapport de sortie transmis avec des
                                    résultats pour cette sélection.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                </div>
            ) : (
                !error && (
                    <p className="text-sm text-muted-foreground">
                        Les statistiques ne sont pas disponibles pour le moment.
                    </p>
                )
            )}
        </section>
    );
}
