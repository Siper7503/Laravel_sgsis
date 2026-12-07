import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { useHttp } from '@inertiajs/react';
import { CalendarClock, Pencil, RefreshCw, X } from 'lucide-react';
import {
    index as deadlinesIndex,
    store as createDeadline,
    update as updateDeadline,
} from '@/actions/App/Http/Controllers/Api/AnnualReportDeadlineController';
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

type ReportType = 'rentree' | 'sortie';
type AgentScope = 'all_agents' | 'proviseur' | 'directeur_ecole';

type AnnualReportDeadline = {
    id: number;
    school_year: string;
    report_type: ReportType;
    agent_function_scope: AgentScope;
    due_at: string;
    is_active: boolean;
    is_submission_reopened: boolean;
};

type DeadlineForm = {
    school_year: string;
    report_type: ReportType;
    agent_function_scope: AgentScope;
    due_at: string;
    is_active: boolean;
    is_submission_reopened: boolean;
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
};

type ApiEnvelope<T> = {
    message?: string;
    data: T;
};

const reportTypeLabels: Record<ReportType, string> = {
    rentree: 'Rentrée',
    sortie: 'Sortie',
};

const agentScopeLabels: Record<AgentScope, string> = {
    all_agents: 'Tous les agents',
    proviseur: 'Proviseurs',
    directeur_ecole: 'Directeurs d’école',
};

const initialForm: DeadlineForm = {
    school_year: '',
    report_type: 'rentree',
    agent_function_scope: 'all_agents',
    due_at: '',
    is_active: true,
    is_submission_reopened: false,
};

function formatDate(value: string): string {
    return new Intl.DateTimeFormat('fr-FR', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

function toLocalDateTime(value: string): string {
    const date = new Date(value);
    const localDate = new Date(
        date.getTime() - date.getTimezoneOffset() * 60_000,
    );

    return localDate.toISOString().slice(0, 16);
}

function firstError(
    errors: Record<string, string>,
    fields: string[],
): string | null {
    for (const field of fields) {
        if (errors[field]) {
            return errors[field];
        }
    }

    return null;
}

export function DeadlineManagement({ canManage }: { canManage: boolean }) {
    const [deadlines, setDeadlines] = useState<AnnualReportDeadline[]>([]);
    const [listError, setListError] = useState('');
    const [formMessage, setFormMessage] = useState('');
    const [selectedDeadlineId, setSelectedDeadlineId] = useState<number | null>(
        null,
    );
    const [formErrors, setFormErrors] = useState<Record<string, string>>({});
    const [currentPage, setCurrentPage] = useState(1);

    const deadlineList = useHttp<
        Record<string, never>,
        Paginated<AnnualReportDeadline>
    >({});
    const deadlineForm = useHttp<
        DeadlineForm,
        ApiEnvelope<AnnualReportDeadline>
    >(initialForm);

    const loadDeadlines = useCallback(
        async (page = 1) => {
            setListError('');

            await deadlineList.get(deadlinesIndex.url({ query: { page } }), {
                onSuccess: (response) => {
                    setDeadlines(response.data);
                    setCurrentPage(response.current_page);
                },
                onHttpException: () =>
                    setListError('Les échéances ne peuvent pas être chargées.'),
                onNetworkError: () =>
                    setListError(
                        'Connexion impossible. Vérifie le serveur puis réessaie.',
                    ),
            });
        },
        [deadlineList.get],
    );

    useEffect(() => {
        void loadDeadlines();
    }, [loadDeadlines]);

    function resetForm(): void {
        setSelectedDeadlineId(null);
        setFormMessage('');
        setFormErrors({});
        deadlineForm.reset();
    }

    function editDeadline(deadline: AnnualReportDeadline): void {
        setSelectedDeadlineId(deadline.id);
        setFormMessage('');
        setFormErrors({});
        deadlineForm.setData({
            school_year: deadline.school_year,
            report_type: deadline.report_type,
            agent_function_scope: deadline.agent_function_scope,
            due_at: toLocalDateTime(deadline.due_at),
            is_active: deadline.is_active,
            is_submission_reopened: deadline.is_submission_reopened,
        });
    }

    function submitDeadline(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        setFormMessage('');
        setFormErrors({});

        const callbacks = {
            onSuccess: (response: ApiEnvelope<AnnualReportDeadline>) => {
                resetForm();
                setFormMessage(
                    response.message ??
                        (selectedDeadlineId
                            ? 'Échéance mise à jour.'
                            : 'Échéance créée.'),
                );
                void loadDeadlines(currentPage);
            },
            onError: (errors: Record<string, string>) => {
                setFormErrors(errors);
                setFormMessage(
                    firstError(errors, [
                        'school_year',
                        'report_type',
                        'agent_function_scope',
                        'due_at',
                    ]) ?? 'Vérifie les champs de l’échéance.',
                );
            },
            onHttpException: () =>
                setFormMessage('L’échéance n’a pas pu être enregistrée.'),
            onNetworkError: () =>
                setFormMessage(
                    'Connexion impossible. Vérifie le serveur puis réessaie.',
                ),
        };

        if (selectedDeadlineId) {
            void deadlineForm.put(
                updateDeadline.url(selectedDeadlineId),
                callbacks,
            );

            return;
        }

        void deadlineForm.post(createDeadline.url(), callbacks);
    }

    const now = Date.now();

    return (
        <Card>
            <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3">
                <div className="flex flex-col gap-1">
                    <CardTitle>Échéances des rapports</CardTitle>
                    <CardDescription>
                        {canManage
                            ? 'Configure les dates limites et les réouvertures de dépôt.'
                            : 'Consulte les périodes de dépôt ouvertes pour ta fonction.'}
                    </CardDescription>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={deadlineList.processing}
                    onClick={() => void loadDeadlines()}
                >
                    <RefreshCw /> Actualiser
                </Button>
            </CardHeader>
            <CardContent className="flex flex-col gap-6">
                {canManage && (
                    <form
                        className="grid gap-4 rounded-md border p-4 md:grid-cols-2 xl:grid-cols-3"
                        onSubmit={submitDeadline}
                    >
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="deadline-school-year">
                                Année scolaire
                            </Label>
                            <Input
                                id="deadline-school-year"
                                placeholder="2026-2027"
                                pattern="\d{4}-\d{4}"
                                required
                                disabled={selectedDeadlineId !== null}
                                value={deadlineForm.data.school_year}
                                onChange={(event) =>
                                    deadlineForm.setData(
                                        'school_year',
                                        event.target.value,
                                    )
                                }
                            />
                            {formErrors.school_year && (
                                <p className="text-sm text-destructive">
                                    {formErrors.school_year}
                                </p>
                            )}
                        </div>

                        <div className="flex flex-col gap-2">
                            <Label htmlFor="deadline-report-type">
                                Type de rapport
                            </Label>
                            <select
                                id="deadline-report-type"
                                className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50"
                                disabled={selectedDeadlineId !== null}
                                value={deadlineForm.data.report_type}
                                onChange={(event) =>
                                    deadlineForm.setData(
                                        'report_type',
                                        event.target.value as ReportType,
                                    )
                                }
                            >
                                {Object.entries(reportTypeLabels).map(
                                    ([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </select>
                        </div>

                        <div className="flex flex-col gap-2">
                            <Label htmlFor="deadline-agent-scope">
                                Agents concernés
                            </Label>
                            <select
                                id="deadline-agent-scope"
                                className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50"
                                disabled={selectedDeadlineId !== null}
                                value={deadlineForm.data.agent_function_scope}
                                onChange={(event) =>
                                    deadlineForm.setData(
                                        'agent_function_scope',
                                        event.target.value as AgentScope,
                                    )
                                }
                            >
                                {Object.entries(agentScopeLabels).map(
                                    ([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </select>
                        </div>

                        <div className="flex flex-col gap-2">
                            <Label htmlFor="deadline-due-at">
                                Date limite de dépôt
                            </Label>
                            <Input
                                id="deadline-due-at"
                                type="datetime-local"
                                required
                                disabled={!canManage}
                                value={deadlineForm.data.due_at}
                                onChange={(event) =>
                                    deadlineForm.setData(
                                        'due_at',
                                        event.target.value,
                                    )
                                }
                            />
                            {formErrors.due_at && (
                                <p className="text-sm text-destructive">
                                    {formErrors.due_at}
                                </p>
                            )}
                        </div>

                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={deadlineForm.data.is_active}
                                onChange={(event) =>
                                    deadlineForm.setData(
                                        'is_active',
                                        event.target.checked,
                                    )
                                }
                            />
                            Échéance active
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={
                                    deadlineForm.data.is_submission_reopened
                                }
                                onChange={(event) =>
                                    deadlineForm.setData((data) => ({
                                        ...data,
                                        is_submission_reopened:
                                            event.target.checked,
                                        is_active: event.target.checked
                                            ? true
                                            : data.is_active,
                                    }))
                                }
                            />
                            Réouvrir le dépôt après échéance
                        </label>

                        <div className="flex flex-wrap items-center gap-2 md:col-span-2 xl:col-span-3">
                            <Button
                                type="submit"
                                disabled={deadlineForm.processing}
                            >
                                {selectedDeadlineId
                                    ? 'Enregistrer les changements'
                                    : 'Créer l’échéance'}
                            </Button>
                            {selectedDeadlineId && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={resetForm}
                                >
                                    <X /> Annuler la modification
                                </Button>
                            )}
                            {formMessage && (
                                <p
                                    role="status"
                                    className="text-sm text-muted-foreground"
                                >
                                    {formMessage}
                                </p>
                            )}
                        </div>
                    </form>
                )}

                {listError && (
                    <p role="alert" className="text-sm text-destructive">
                        {listError}
                    </p>
                )}

                {deadlineList.processing && deadlines.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Chargement des échéances…
                    </p>
                ) : deadlines.length === 0 ? (
                    <p className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground">
                        Aucune échéance n’est configurée pour ton profil.
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-md border">
                        <table className="w-full text-left text-sm">
                            <thead className="bg-muted/60 text-muted-foreground">
                                <tr>
                                    <th className="px-3 py-2">Année</th>
                                    <th className="px-3 py-2">Rapport</th>
                                    <th className="px-3 py-2">Fonction</th>
                                    <th className="px-3 py-2">Date limite</th>
                                    <th className="px-3 py-2">État</th>
                                    {canManage && (
                                        <th className="px-3 py-2">Action</th>
                                    )}
                                </tr>
                            </thead>
                            <tbody>
                                {deadlines.map((deadline) => {
                                    const isOverdue =
                                        new Date(deadline.due_at).getTime() <
                                        now;

                                    return (
                                        <tr
                                            key={deadline.id}
                                            className="border-t"
                                        >
                                            <td className="px-3 py-3">
                                                {deadline.school_year}
                                            </td>
                                            <td className="px-3 py-3">
                                                Rapport de{' '}
                                                {reportTypeLabels[
                                                    deadline.report_type
                                                ].toLocaleLowerCase('fr-FR')}
                                            </td>
                                            <td className="px-3 py-3">
                                                {
                                                    agentScopeLabels[
                                                        deadline
                                                            .agent_function_scope
                                                    ]
                                                }
                                            </td>
                                            <td className="px-3 py-3">
                                                {formatDate(deadline.due_at)}
                                            </td>
                                            <td className="px-3 py-3">
                                                {!deadline.is_active ? (
                                                    <Badge variant="secondary">
                                                        Désactivée
                                                    </Badge>
                                                ) : deadline.is_submission_reopened ? (
                                                    <Badge variant="outline">
                                                        Dépôt réouvert
                                                    </Badge>
                                                ) : isOverdue ? (
                                                    <Badge variant="destructive">
                                                        Échéance dépassée
                                                    </Badge>
                                                ) : (
                                                    <Badge variant="secondary">
                                                        Dépôt ouvert
                                                    </Badge>
                                                )}
                                            </td>
                                            {canManage && (
                                                <td className="px-3 py-3">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            editDeadline(
                                                                deadline,
                                                            )
                                                        }
                                                    >
                                                        <Pencil /> Modifier
                                                    </Button>
                                                </td>
                                            )}
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
                {deadlineList.response &&
                    deadlineList.response.last_page > 1 && (
                        <div className="flex items-center justify-between gap-3">
                            <p className="text-sm text-muted-foreground">
                                Page {deadlineList.response.current_page} sur{' '}
                                {deadlineList.response.last_page} ·{' '}
                                {deadlineList.response.total} Ã©chÃ©ances
                            </p>
                            <div className="flex gap-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={
                                        currentPage <= 1 ||
                                        deadlineList.processing
                                    }
                                    onClick={() =>
                                        void loadDeadlines(currentPage - 1)
                                    }
                                >
                                    PrÃ©cÃ©dent
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={
                                        currentPage >=
                                            deadlineList.response.last_page ||
                                        deadlineList.processing
                                    }
                                    onClick={() =>
                                        void loadDeadlines(currentPage + 1)
                                    }
                                >
                                    Suivant
                                </Button>
                            </div>
                        </div>
                    )}
                <p className="flex items-center gap-2 text-xs text-muted-foreground">
                    <CalendarClock className="size-4" />
                    Les rapports transmis à temps restent modifiables après
                    retour pour correction, conformément aux règles du serveur.
                </p>
            </CardContent>
        </Card>
    );
}
