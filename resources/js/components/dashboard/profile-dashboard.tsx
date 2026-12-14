import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { Head, Link, useHttp, usePage } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    Eye,
    FileText,
    Pencil,
    Plus,
    RefreshCw,
    School,
    ShieldAlert,
    Send,
    UserCheck,
    Users,
    UserX,
    type LucideIcon,
} from 'lucide-react';
import { index as dashboardSummaryIndex } from '@/actions/App/Http/Controllers/Api/DashboardSummaryController';
import {
    index as annualReportsIndex,
    reviewByDgss,
    reviewByDse,
    show as showAnnualReport,
    submit as submitAnnualReport,
} from '@/actions/App/Http/Controllers/Api/AnnualReportController';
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
import { Label } from '@/components/ui/label';
import { DeadlineManagement } from '@/components/annual-reports/deadline-management';
import { AnnualReportDocument } from '@/components/annual-reports/annual-report-document';
import { AnnualReportEntryForm } from '@/components/annual-reports/annual-report-entry-form';
import { DiscussionCenter } from '@/components/discussions/discussion-center';
import { index as establishmentsPage } from '@/routes/admin/etablissements';
import { index as userManagementPage } from '@/routes/admin/users';
import { dashboard } from '@/routes';
import { page as annualReportsPage } from '@/routes/annual-reports';
import { index as accessRecoveryPage } from '@/routes/superadmin/access-recovery';
import type { User } from '@/types/auth';

type AnnualReportStatus =
    | 'draft'
    | 'submitted_to_dse'
    | 'returned_to_agent'
    | 'submitted_to_dgss'
    | 'returned_to_dse'
    | 'approved';

type AnnualReportType = 'rentree' | 'sortie';

type EstablishmentSummary = {
    id: number;
    nom: string;
    code: string;
    type: 'primaire' | 'secondaire';
    statut?: 'public' | 'prive' | null;
    arrondissement: string | null;
};

type AnnualReportSummary = {
    id: number;
    school_year: string;
    report_type: AnnualReportType;
    status: AnnualReportStatus;
    submitted_at: string | null;
    updated_at: string;
    etablissement: EstablishmentSummary;
    creator: { id: number; name: string };
};

type AnnualReportEvent = {
    id: number;
    action: string;
    from_status: AnnualReportStatus | null;
    to_status: AnnualReportStatus;
    comment: string | null;
    created_at: string;
    actor: { id: number; name: string };
};

type AnnualReport = AnnualReportSummary & {
    form_version: number;
    data: Record<string, unknown>;
    events: AnnualReportEvent[];
};

type ApiEnvelope<T> = { data: T };

type DashboardSummary = {
    etablissements: {
        total: number;
        actifs: number;
        inactifs: number;
    };
    rapports_annuels: {
        total: number;
        par_type: Record<AnnualReportType, number>;
    };
    utilisateurs?: {
        total: number;
        actifs: number;
        inactifs: number;
    };
    recuperations?: {
        comptes: number;
        double_authentification: number;
        total: number;
    };
};

type DashboardMetric = {
    title: string;
    value: number;
    description: string;
    href: string;
    icon: LucideIcon;
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
};

type ReportFilters = {
    school_year: string;
    status: string;
    report_type: string;
};

type ReviewPayload = {
    decision: 'forward' | 'return' | 'approve';
    comment: string;
};

const statusLabels: Record<AnnualReportStatus, string> = {
    draft: 'Brouillon',
    submitted_to_dse: 'Transmis à la DSE',
    returned_to_agent: 'À corriger par l’établissement',
    submitted_to_dgss: 'Transmis à la DGSS',
    returned_to_dse: 'Retourné à la DSE',
    approved: 'Validé',
};

const reportTypeLabels: Record<AnnualReportType, string> = {
    rentree: 'Rapport de rentrée',
    sortie: 'Rapport de sortie',
};

const emptyFilters: ReportFilters = {
    school_year: '',
    status: '',
    report_type: '',
};

function formatDate(value: string | null): string {
    if (!value) {
        return 'Non transmis';
    }

    return new Intl.DateTimeFormat('fr-FR', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

function isDseReviewer(user: User): boolean {
    return (
        user.role === 'admin' &&
        user.organizational_function === 'directeur_dse'
    );
}

function isDgssReviewer(user: User): boolean {
    return (
        user.role === 'admin' &&
        user.organizational_function === 'directeur_dgss'
    );
}

export type DashboardProfile =
    | 'superadmin'
    | 'dse'
    | 'dgss'
    | 'primaire'
    | 'secondaire'
    | 'usager';

const profileContent: Record<
    DashboardProfile,
    { title: string; description: string }
> = {
    superadmin: {
        title: 'Administration générale',
        description:
            'Pilotez les comptes, les indicateurs et les activités de la plateforme SGSIS-CO.',
    },
    dse: {
        title: 'Direction des statistiques de l’éducation',
        description:
            'Suivez les rapports transmis par les établissements et organisez leur validation par la DSE.',
    },
    dgss: {
        title: 'Direction générale des statistiques et de la scolarité',
        description:
            'Examinez les rapports transmis par la DSE et assurez leur validation finale.',
    },
    primaire: {
        title: 'Espace des établissements primaires',
        description:
            'Préparez et suivez les rapports annuels de votre établissement primaire.',
    },
    secondaire: {
        title: 'Espace des établissements secondaires',
        description:
            'Préparez et suivez les rapports annuels de votre établissement secondaire.',
    },
    usager: {
        title: 'Espace usager',
        description:
            'Consultez les informations disponibles pour votre profil.',
    },
};

function profileForUser(user: User): DashboardProfile {
    if (user.role === 'admin') {
        return isDseReviewer(user) ? 'dse' : 'dgss';
    }

    if (user.role === 'agent') {
        return user.organizational_function === 'directeur_ecole'
            ? 'primaire'
            : 'secondaire';
    }

    return user.role;
}

function DashboardMetricCard({ metric }: { metric: DashboardMetric }) {
    const Icon = metric.icon;

    return (
        <Link
            href={metric.href}
            className="block rounded-xl focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
        >
            <Card className="h-full transition-colors hover:border-primary/50">
                <CardHeader className="flex-row items-start justify-between gap-4">
                    <div className="flex flex-col gap-1.5">
                        <CardTitle>{metric.title}</CardTitle>
                        <CardDescription>{metric.description}</CardDescription>
                    </div>
                    <span className="rounded-lg bg-muted p-2 text-muted-foreground">
                        <Icon aria-hidden="true" className="size-5" />
                    </span>
                </CardHeader>
                <CardContent>
                    <p className="text-3xl font-semibold tracking-tight">
                        {metric.value.toLocaleString('fr-FR')}
                    </p>
                </CardContent>
            </Card>
        </Link>
    );
}

export default function ProfileDashboard({
    profile,
    view = 'dashboard',
}: {
    profile?: DashboardProfile;
    view?: 'dashboard' | 'annual-reports';
}) {
    const { auth } = usePage().props;
    const user = auth.user;
    const activeProfile = profile ?? profileForUser(user);
    const isAnnualReportsPage = view === 'annual-reports';
    const canViewReports =
        user.role === 'agent' ||
        user.role === 'superadmin' ||
        isDseReviewer(user) ||
        isDgssReviewer(user);
    const canReviewDgss = isDgssReviewer(user);

    const [filters, setFilters] = useState<ReportFilters>(emptyFilters);
    const [filterDraft, setFilterDraft] = useState<ReportFilters>(emptyFilters);
    const [listError, setListError] = useState('');
    const [detailError, setDetailError] = useState('');
    const [actionMessage, setActionMessage] = useState('');
    const [summaryError, setSummaryError] = useState('');
    const [selectedReport, setSelectedReport] = useState<AnnualReport | null>(
        null,
    );
    const [isCreatingReport, setIsCreatingReport] = useState(false);
    const [isEditingReport, setIsEditingReport] = useState(false);
    const [currentPage, setCurrentPage] = useState(1);

    const reportList = useHttp<
        Record<string, string>,
        Paginated<AnnualReportSummary>
    >({});
    const summaryRequest = useHttp<
        Record<string, never>,
        ApiEnvelope<DashboardSummary>
    >({});
    const reportDetail = useHttp<
        Record<string, never>,
        ApiEnvelope<AnnualReport>
    >({});
    const submitRequest = useHttp<
        Record<string, never>,
        ApiEnvelope<AnnualReport>
    >({});
    const reviewRequest = useHttp<ReviewPayload, ApiEnvelope<AnnualReport>>({
        decision: canReviewDgss ? 'approve' : 'forward',
        comment: '',
    });

    const loadReports = useCallback(
        async (query: ReportFilters, page = 1) => {
            setListError('');

            const parameters: Record<string, string | number> = { page };
            if (query.school_year.trim()) {
                parameters.school_year = query.school_year.trim();
            }
            if (query.status) {
                parameters.status = query.status;
            }
            if (query.report_type) {
                parameters.report_type = query.report_type;
            }

            await reportList.get(
                annualReportsIndex.url({ query: parameters }),
                {
                    onError: () =>
                        setListError(
                            'La liste des rapports ne peut pas être chargée.',
                        ),
                    onHttpException: () =>
                        setListError(
                            'La liste des rapports ne peut pas être chargée.',
                        ),
                    onNetworkError: () =>
                        setListError(
                            'Connexion impossible. Vérifie le serveur puis réessaie.',
                        ),
                },
            );
        },
        [reportList.get],
    );

    const loadReport = useCallback(
        async (reportId: number) => {
            setDetailError('');
            setSelectedReport(null);

            await reportDetail.get(showAnnualReport.url(reportId), {
                onSuccess: (response) => setSelectedReport(response.data),
                onHttpException: () =>
                    setDetailError('Ce rapport ne peut pas être consulté.'),
                onNetworkError: () =>
                    setDetailError(
                        'Connexion impossible. Vérifie le serveur puis réessaie.',
                    ),
            });
        },
        [reportDetail.get],
    );

    useEffect(() => {
        if (canViewReports && isAnnualReportsPage) {
            void loadReports(emptyFilters);
        }
    }, [canViewReports, isAnnualReportsPage, loadReports]);

    useEffect(() => {
        if (!canViewReports || isAnnualReportsPage) {
            return;
        }

        setSummaryError('');
        void summaryRequest.get(dashboardSummaryIndex.url(), {
            onHttpException: () =>
                setSummaryError(
                    'Les indicateurs du tableau de bord ne peuvent pas être chargés.',
                ),
            onNetworkError: () =>
                setSummaryError(
                    'Connexion impossible. Vérifie le serveur puis réessaie.',
                ),
        });
    }, [canViewReports, isAnnualReportsPage, summaryRequest.get]);

    function applyFilters(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setFilters(filterDraft);
        setCurrentPage(1);
        void loadReports(filterDraft, 1);
    }

    async function refreshReports(): Promise<void> {
        await loadReports(filters, currentPage);
        if (selectedReport) {
            await loadReport(selectedReport.id);
        }
    }

    function handleReportSaved(reportId: number): void {
        setIsCreatingReport(false);
        setIsEditingReport(false);
        void loadReports(filters, currentPage);
        void loadReport(reportId);
    }

    function submitReport(report: AnnualReport): void {
        setActionMessage('');
        void submitRequest.post(submitAnnualReport.url(report.id), {
            onSuccess: () => {
                setActionMessage('Le rapport a été transmis à la DSE.');
                void refreshReports();
            },
            onError: (errors) =>
                setActionMessage(
                    errors.data ??
                        errors.deadline ??
                        errors.status ??
                        'Le rapport ne peut pas être transmis.',
                ),
            onHttpException: () =>
                setActionMessage(
                    'Le rapport ne peut pas être transmis. Vérifie son contenu et l’échéance.',
                ),
            onNetworkError: () =>
                setActionMessage(
                    'Connexion impossible. Vérifie le serveur puis réessaie.',
                ),
        });
    }

    function reviewReport(report: AnnualReport): void {
        setActionMessage('');
        const review = isDseReviewer(user) ? reviewByDse : reviewByDgss;

        void reviewRequest.post(review.url(report.id), {
            onSuccess: () => {
                setActionMessage('La décision a été enregistrée.');
                void refreshReports();
            },
            onError: (errors) =>
                setActionMessage(
                    errors.comment ??
                        errors.decision ??
                        'La décision n’a pas pu être enregistrée.',
                ),
            onHttpException: () =>
                setActionMessage('La décision n’a pas pu être enregistrée.'),
            onNetworkError: () =>
                setActionMessage(
                    'Connexion impossible. Vérifie le serveur puis réessaie.',
                ),
        });
    }

    function changePage(page: number): void {
        setCurrentPage(page);
        void loadReports(filters, page);
    }

    const page = reportList.response;
    const summary = summaryRequest.response?.data;
    const dashboardMetrics: DashboardMetric[] = summary
        ? [
              {
                  title:
                      user.role === 'agent'
                          ? 'Établissements assignés'
                          : 'Établissements',
                  value: summary.etablissements.total,
                  description:
                      user.role === 'agent'
                          ? 'Établissements de votre périmètre de suivi'
                          : `${summary.etablissements.actifs} actifs · ${summary.etablissements.inactifs} inactifs`,
                  href:
                      user.role === 'agent'
                          ? annualReportsPage.url()
                          : establishmentsPage.url(),
                  icon: School,
              },
              {
                  title: 'Rapports annuels',
                  value: summary.rapports_annuels.total,
                  description: 'Tous les rapports accessibles à votre profil',
                  href: annualReportsPage.url(),
                  icon: FileText,
              },
              {
                  title: 'Rapports de rentrée',
                  value: summary.rapports_annuels.par_type.rentree,
                  description: 'Rapports de rentrée accessibles',
                  href: annualReportsPage.url(),
                  icon: FileText,
              },
              {
                  title: 'Rapports de sortie',
                  value: summary.rapports_annuels.par_type.sortie,
                  description: 'Rapports de sortie accessibles',
                  href: annualReportsPage.url(),
                  icon: FileText,
              },
              ...(summary.utilisateurs
                  ? [
                        {
                            title: 'Comptes utilisateurs',
                            value: summary.utilisateurs.total,
                            description: 'Total des comptes gérés',
                            href: userManagementPage.url(),
                            icon: Users,
                        },
                        {
                            title: 'Comptes actifs',
                            value: summary.utilisateurs.actifs,
                            description: 'Comptes pouvant accéder au système',
                            href: userManagementPage.url(),
                            icon: UserCheck,
                        },
                        {
                            title: 'Comptes inactifs ou désactivés',
                            value: summary.utilisateurs.inactifs,
                            description: 'Comptes dont l’accès est désactivé',
                            href: userManagementPage.url(),
                            icon: UserX,
                        },
                    ]
                  : []),
              ...(summary.recuperations
                  ? [
                        {
                            title: 'Récupérations en attente',
                            value: summary.recuperations.total,
                            description: `${summary.recuperations.comptes} compte(s) · ${summary.recuperations.double_authentification} réinitialisation(s) 2FA`,
                            href: accessRecoveryPage.url(),
                            icon: ShieldAlert,
                        },
                    ]
                  : []),
          ]
        : [];
    const canReviewDse = isDseReviewer(user);
    const canSubmitSelected =
        user.role === 'agent' &&
        selectedReport !== null &&
        ['draft', 'returned_to_agent'].includes(selectedReport.status);
    const canReviewSelected =
        selectedReport !== null &&
        ((canReviewDse &&
            ['submitted_to_dse', 'returned_to_dse'].includes(
                selectedReport.status,
            )) ||
            (canReviewDgss && selectedReport.status === 'submitted_to_dgss'));

    return (
        <>
            <Head
                title={
                    isAnnualReportsPage
                        ? 'Rapports annuels'
                        : profileContent[activeProfile].title
                }
            />
            <main className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="flex flex-col gap-2">
                        {!isAnnualReportsPage && (
                            <p className="text-sm text-muted-foreground">
                                Bienvenue, {user.name}
                            </p>
                        )}
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {isAnnualReportsPage
                                ? 'Rapports annuels'
                                : profileContent[activeProfile].title}
                        </h1>
                        <p className="max-w-3xl text-sm text-muted-foreground">
                            {isAnnualReportsPage
                                ? 'Consulte les rapports accessibles à ton profil et suis leur avancement.'
                                : profileContent[activeProfile].description}
                        </p>
                    </div>
                    {isAnnualReportsPage && canViewReports && (
                        <Button
                            type="button"
                            variant="outline"
                            disabled={reportList.processing}
                            onClick={() => void refreshReports()}
                        >
                            <RefreshCw /> Actualiser
                        </Button>
                    )}
                </header>

                {!isAnnualReportsPage && canViewReports && (
                    <section
                        aria-label="Indicateurs du tableau de bord"
                        className="flex flex-col gap-4"
                    >
                        <h2 className="text-lg font-semibold tracking-tight">
                            Vue d’ensemble
                        </h2>
                        {summaryError && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {summaryError}
                            </p>
                        )}
                        {summaryRequest.processing && !summary && (
                            <p
                                role="status"
                                className="text-sm text-muted-foreground"
                            >
                                Chargement des indicateurs…
                            </p>
                        )}
                        {summary && (
                            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                                {dashboardMetrics.map((metric) => (
                                    <DashboardMetricCard
                                        key={metric.title}
                                        metric={metric}
                                    />
                                ))}
                            </div>
                        )}
                    </section>
                )}

                {isAnnualReportsPage && canViewReports && (
                    <>
                        {(isCreatingReport || isEditingReport) && (
                            <AnnualReportEntryForm
                                report={isEditingReport ? selectedReport : null}
                                onSaved={handleReportSaved}
                                onCancel={() => {
                                    setIsCreatingReport(false);
                                    setIsEditingReport(false);
                                }}
                            />
                        )}
                        <Card>
                            <CardHeader>
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <CardTitle>Rapports annuels</CardTitle>
                                        <CardDescription>
                                            Consulte les rapports accessibles à
                                            ton profil et suis leur avancement.
                                        </CardDescription>
                                    </div>
                                    {user.role === 'agent' && (
                                        <Button
                                            type="button"
                                            onClick={() => {
                                                setIsEditingReport(false);
                                                setIsCreatingReport(true);
                                            }}
                                        >
                                            <Plus /> Nouveau rapport
                                        </Button>
                                    )}
                                </div>
                            </CardHeader>
                            <CardContent>
                                <form
                                    className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"
                                    onSubmit={applyFilters}
                                >
                                    <div className="flex flex-col gap-2">
                                        <Label htmlFor="school-year">
                                            Année scolaire
                                        </Label>
                                        <Input
                                            id="school-year"
                                            placeholder="2026-2027"
                                            value={filterDraft.school_year}
                                            onChange={(event) =>
                                                setFilterDraft({
                                                    ...filterDraft,
                                                    school_year:
                                                        event.target.value,
                                                })
                                            }
                                        />
                                    </div>
                                    <div className="flex flex-col gap-2">
                                        <Label htmlFor="report-status">
                                            État du rapport
                                        </Label>
                                        <select
                                            id="report-status"
                                            className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                            value={filterDraft.status}
                                            onChange={(event) =>
                                                setFilterDraft({
                                                    ...filterDraft,
                                                    status: event.target.value,
                                                })
                                            }
                                        >
                                            <option value="">
                                                Tous les états visibles
                                            </option>
                                            {Object.entries(statusLabels).map(
                                                ([value, label]) => (
                                                    <option
                                                        key={value}
                                                        value={value}
                                                    >
                                                        {label}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                    </div>
                                    <div className="flex flex-col gap-2">
                                        <Label htmlFor="report-type">
                                            Type de rapport
                                        </Label>
                                        <select
                                            id="report-type"
                                            className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                            value={filterDraft.report_type}
                                            onChange={(event) =>
                                                setFilterDraft({
                                                    ...filterDraft,
                                                    report_type:
                                                        event.target.value,
                                                })
                                            }
                                        >
                                            <option value="">
                                                Tous les types
                                            </option>
                                            {Object.entries(
                                                reportTypeLabels,
                                            ).map(([value, label]) => (
                                                <option
                                                    key={value}
                                                    value={value}
                                                >
                                                    {label}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="flex items-end gap-2">
                                        <Button
                                            type="submit"
                                            disabled={reportList.processing}
                                        >
                                            Filtrer
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            onClick={() => {
                                                setFilterDraft(emptyFilters);
                                                setFilters(emptyFilters);
                                                setCurrentPage(1);
                                                void loadReports(
                                                    emptyFilters,
                                                    1,
                                                );
                                            }}
                                        >
                                            Réinitialiser
                                        </Button>
                                    </div>
                                </form>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Suivi des transmissions</CardTitle>
                                <CardDescription>
                                    {page?.total ?? 0} rapport(s) trouvé(s).
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="flex flex-col gap-4">
                                {listError && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {listError}
                                    </p>
                                )}
                                {reportList.processing && !page ? (
                                    <p className="text-sm text-muted-foreground">
                                        Chargement des rapports…
                                    </p>
                                ) : page?.data.length ? (
                                    <div className="overflow-x-auto rounded-md border">
                                        <table className="w-full text-left text-sm">
                                            <thead className="bg-muted/60 text-muted-foreground">
                                                <tr>
                                                    <th className="px-3 py-2">
                                                        Établissement
                                                    </th>
                                                    <th className="px-3 py-2">
                                                        Année
                                                    </th>
                                                    <th className="px-3 py-2">
                                                        Type
                                                    </th>
                                                    <th className="px-3 py-2">
                                                        État
                                                    </th>
                                                    <th className="px-3 py-2">
                                                        Dernière transmission
                                                    </th>
                                                    <th className="px-3 py-2">
                                                        Détail
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {page.data.map((report) => (
                                                    <tr
                                                        key={report.id}
                                                        className="border-t"
                                                    >
                                                        <td className="px-3 py-3">
                                                            <p className="font-medium">
                                                                {
                                                                    report
                                                                        .etablissement
                                                                        .nom
                                                                }
                                                            </p>
                                                            <p className="text-xs text-muted-foreground">
                                                                {
                                                                    report
                                                                        .etablissement
                                                                        .code
                                                                }
                                                                {report
                                                                    .etablissement
                                                                    .arrondissement
                                                                    ? ` · ${report.etablissement.arrondissement}`
                                                                    : ''}
                                                            </p>
                                                        </td>
                                                        <td className="px-3 py-3">
                                                            {report.school_year}
                                                        </td>
                                                        <td className="px-3 py-3">
                                                            {
                                                                reportTypeLabels[
                                                                    report
                                                                        .report_type
                                                                ]
                                                            }
                                                        </td>
                                                        <td className="px-3 py-3">
                                                            <Badge
                                                                variant={
                                                                    report.status ===
                                                                    'approved'
                                                                        ? 'default'
                                                                        : 'secondary'
                                                                }
                                                            >
                                                                {
                                                                    statusLabels[
                                                                        report
                                                                            .status
                                                                    ]
                                                                }
                                                            </Badge>
                                                        </td>
                                                        <td className="px-3 py-3">
                                                            {formatDate(
                                                                report.submitted_at,
                                                            )}
                                                        </td>
                                                        <td className="px-3 py-3">
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() => {
                                                                    setActionMessage(
                                                                        '',
                                                                    );
                                                                    reviewRequest.reset();
                                                                    void loadReport(
                                                                        report.id,
                                                                    );
                                                                }}
                                                            >
                                                                <Eye /> Ouvrir
                                                            </Button>
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                ) : (
                                    <p className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground">
                                        Aucun rapport ne correspond à ces
                                        filtres.
                                    </p>
                                )}

                                {page && page.last_page > 1 && (
                                    <div className="flex items-center justify-between gap-3">
                                        <p className="text-sm text-muted-foreground">
                                            Page {page.current_page} sur{' '}
                                            {page.last_page}
                                        </p>
                                        <div className="flex gap-2">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={
                                                    page.current_page <= 1 ||
                                                    reportList.processing
                                                }
                                                onClick={() =>
                                                    changePage(
                                                        page.current_page - 1,
                                                    )
                                                }
                                            >
                                                <ArrowUp /> Précédent
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={
                                                    page.current_page >=
                                                        page.last_page ||
                                                    reportList.processing
                                                }
                                                onClick={() =>
                                                    changePage(
                                                        page.current_page + 1,
                                                    )
                                                }
                                            >
                                                Suivant <ArrowDown />
                                            </Button>
                                        </div>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {(reportDetail.processing ||
                            detailError ||
                            selectedReport) && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Détail du rapport</CardTitle>
                                    {selectedReport && (
                                        <CardDescription>
                                            {selectedReport.etablissement.nom} ·{' '}
                                            {selectedReport.school_year} ·{' '}
                                            {
                                                reportTypeLabels[
                                                    selectedReport.report_type
                                                ]
                                            }
                                        </CardDescription>
                                    )}
                                </CardHeader>
                                <CardContent className="flex flex-col gap-5">
                                    {reportDetail.processing && (
                                        <p className="text-sm text-muted-foreground">
                                            Chargement du rapport…
                                        </p>
                                    )}
                                    {detailError && (
                                        <p
                                            role="alert"
                                            className="text-sm text-destructive"
                                        >
                                            {detailError}
                                        </p>
                                    )}
                                    {selectedReport && (
                                        <>
                                            <div className="flex flex-wrap items-center justify-between gap-3">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Badge variant="secondary">
                                                        {
                                                            statusLabels[
                                                                selectedReport
                                                                    .status
                                                            ]
                                                        }
                                                    </Badge>
                                                    <span className="text-sm text-muted-foreground">
                                                        Créé par{' '}
                                                        {
                                                            selectedReport
                                                                .creator.name
                                                        }{' '}
                                                        · Modifié le{' '}
                                                        {formatDate(
                                                            selectedReport.updated_at,
                                                        )}
                                                    </span>
                                                </div>
                                            </div>

                                            <AnnualReportDocument
                                                report={selectedReport}
                                            />

                                            {canSubmitSelected && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    onClick={() => {
                                                        setIsCreatingReport(
                                                            false,
                                                        );
                                                        setIsEditingReport(
                                                            true,
                                                        );
                                                    }}
                                                >
                                                    <Pencil /> Modifier le
                                                    brouillon
                                                </Button>
                                            )}

                                            {selectedReport.events.length >
                                                0 && (
                                                <section className="flex flex-col gap-3">
                                                    <h3 className="font-semibold">
                                                        Historique
                                                    </h3>
                                                    <ol className="flex flex-col gap-3 border-l pl-4">
                                                        {selectedReport.events.map(
                                                            (event) => (
                                                                <li
                                                                    key={
                                                                        event.id
                                                                    }
                                                                    className="flex flex-col gap-1 text-sm"
                                                                >
                                                                    <span className="font-medium">
                                                                        {
                                                                            event
                                                                                .actor
                                                                                .name
                                                                        }{' '}
                                                                        ·{' '}
                                                                        {
                                                                            statusLabels[
                                                                                event
                                                                                    .to_status
                                                                            ]
                                                                        }
                                                                    </span>
                                                                    <span className="text-muted-foreground">
                                                                        {formatDate(
                                                                            event.created_at,
                                                                        )}
                                                                        {event.comment
                                                                            ? ` · ${event.comment}`
                                                                            : ''}
                                                                    </span>
                                                                </li>
                                                            ),
                                                        )}
                                                    </ol>
                                                </section>
                                            )}

                                            {canReviewSelected && (
                                                <section className="flex flex-col gap-4 rounded-md border p-4">
                                                    <div>
                                                        <h3 className="font-semibold">
                                                            Décision de
                                                            validation
                                                        </h3>
                                                        <p className="text-sm text-muted-foreground">
                                                            Un commentaire est
                                                            obligatoire pour
                                                            retourner un
                                                            rapport.
                                                        </p>
                                                    </div>
                                                    <div className="flex flex-wrap gap-2">
                                                        {canReviewDse ? (
                                                            <>
                                                                <Button
                                                                    type="button"
                                                                    variant={
                                                                        reviewRequest
                                                                            .data
                                                                            .decision ===
                                                                        'forward'
                                                                            ? 'default'
                                                                            : 'outline'
                                                                    }
                                                                    onClick={() =>
                                                                        reviewRequest.setData(
                                                                            'decision',
                                                                            'forward',
                                                                        )
                                                                    }
                                                                >
                                                                    <Send />{' '}
                                                                    Transmettre
                                                                    à la DGSS
                                                                </Button>
                                                                <Button
                                                                    type="button"
                                                                    variant={
                                                                        reviewRequest
                                                                            .data
                                                                            .decision ===
                                                                        'return'
                                                                            ? 'destructive'
                                                                            : 'outline'
                                                                    }
                                                                    onClick={() =>
                                                                        reviewRequest.setData(
                                                                            'decision',
                                                                            'return',
                                                                        )
                                                                    }
                                                                >
                                                                    Retourner à
                                                                    l’établissement
                                                                </Button>
                                                            </>
                                                        ) : (
                                                            <>
                                                                <Button
                                                                    type="button"
                                                                    variant={
                                                                        reviewRequest
                                                                            .data
                                                                            .decision ===
                                                                        'approve'
                                                                            ? 'default'
                                                                            : 'outline'
                                                                    }
                                                                    onClick={() =>
                                                                        reviewRequest.setData(
                                                                            'decision',
                                                                            'approve',
                                                                        )
                                                                    }
                                                                >
                                                                    Valider
                                                                    définitivement
                                                                </Button>
                                                                <Button
                                                                    type="button"
                                                                    variant={
                                                                        reviewRequest
                                                                            .data
                                                                            .decision ===
                                                                        'return'
                                                                            ? 'destructive'
                                                                            : 'outline'
                                                                    }
                                                                    onClick={() =>
                                                                        reviewRequest.setData(
                                                                            'decision',
                                                                            'return',
                                                                        )
                                                                    }
                                                                >
                                                                    Retourner à
                                                                    la DSE
                                                                </Button>
                                                            </>
                                                        )}
                                                    </div>
                                                    {reviewRequest.data
                                                        .decision ===
                                                        'return' && (
                                                        <textarea
                                                            aria-label="Motif du retour"
                                                            className="min-h-24 rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                                            maxLength={5000}
                                                            placeholder="Indique le motif du retour…"
                                                            value={
                                                                reviewRequest
                                                                    .data
                                                                    .comment
                                                            }
                                                            onChange={(event) =>
                                                                reviewRequest.setData(
                                                                    'comment',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            required
                                                        />
                                                    )}
                                                    <Button
                                                        type="button"
                                                        className="self-start"
                                                        disabled={
                                                            reviewRequest.processing ||
                                                            (reviewRequest.data
                                                                .decision ===
                                                                'return' &&
                                                                !reviewRequest.data.comment.trim())
                                                        }
                                                        onClick={() =>
                                                            reviewReport(
                                                                selectedReport,
                                                            )
                                                        }
                                                    >
                                                        Enregistrer la décision
                                                    </Button>
                                                </section>
                                            )}

                                            {canSubmitSelected && (
                                                <section className="flex flex-wrap items-center gap-3 rounded-md border p-4">
                                                    <p className="flex-1 text-sm text-muted-foreground">
                                                        La transmission vérifie
                                                        que les rubriques
                                                        obligatoires sont
                                                        complètes et que
                                                        l’échéance est ouverte.
                                                    </p>
                                                    <Button
                                                        type="button"
                                                        disabled={
                                                            submitRequest.processing
                                                        }
                                                        onClick={() =>
                                                            submitReport(
                                                                selectedReport,
                                                            )
                                                        }
                                                    >
                                                        <Send /> Transmettre à
                                                        la DSE
                                                    </Button>
                                                </section>
                                            )}
                                            {actionMessage && (
                                                <p
                                                    role="status"
                                                    className="text-sm text-muted-foreground"
                                                >
                                                    {actionMessage}
                                                </p>
                                            )}
                                        </>
                                    )}
                                </CardContent>
                            </Card>
                        )}
                    </>
                )}
                {!isAnnualReportsPage && !canViewReports && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Bienvenue dans SGSIS</CardTitle>
                            <CardDescription>
                                Les outils associés à ton profil apparaîtront
                                ici.
                            </CardDescription>
                        </CardHeader>
                    </Card>
                )}
                {!isAnnualReportsPage &&
                    (user.role === 'admin' || user.role === 'agent') && (
                        <DiscussionCenter />
                    )}
                {isAnnualReportsPage &&
                    ['superadmin', 'admin', 'agent'].includes(user.role) && (
                        <DeadlineManagement
                            canManage={
                                user.role === 'superadmin' ||
                                user.role === 'admin'
                            }
                        />
                    )}
            </main>
        </>
    );
}

export const profileDashboardLayout = {
    breadcrumbs: [
        {
            title: 'Tableau de bord',
            href: dashboard(),
        },
    ],
};
