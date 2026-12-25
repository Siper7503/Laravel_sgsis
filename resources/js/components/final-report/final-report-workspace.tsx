import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useHttp, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    FileCheck2,
    History,
    Lock,
    RefreshCw,
    RotateCcw,
    Save,
    Send,
    ShieldCheck,
} from 'lucide-react';
import {
    current as currentFinalReport,
    reviewByDgss as reviewFinalReportByDgss,
    store as storeFinalReport,
    submit as submitFinalReport,
    update as updateFinalReport,
} from '@/actions/App/Http/Controllers/Api/FinalReportController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { FinalReportDocument } from '@/components/final-report/final-report-document';
import {
    createEmptyFinalReportData,
    hydrateFinalReportData,
    missingValueCount,
    statusLabels,
    type FinalReport,
    type FinalReportData,
    type FinalReportStatus,
    type FinalReportTemplate,
} from '@/components/final-report/final-report-types';

type ApiEnvelope<T> = {
    data: T;
};

type CurrentFinalReportResponse = {
    data: FinalReport | null;
    template: FinalReportTemplate;
};

type SaveFinalReportPayload = {
    data: FinalReportData;
};

type ReviewPayload = {
    decision: 'approve' | 'return';
    comment: string;
};

type Feedback = {
    tone: 'success' | 'error';
    message: string;
};

const eventActionLabels: Record<string, string> = {
    draft_created: 'Brouillon créé',
    draft_updated: 'Brouillon mis à jour',
    submitted_to_dgss: 'Transmis à la DGSS',
    approved_by_dgss: 'Approuvé par la DGSS',
    returned_to_dse: 'Retourné à la DSE pour correction',
};

const dateFormatter = new Intl.DateTimeFormat('fr-FR', {
    dateStyle: 'medium',
    timeStyle: 'short',
});

function formatDateTime(value: string | null): string {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? value : dateFormatter.format(date);
}

function statusBadgeClass(status: FinalReportStatus): string {
    if (status === 'approved') {
        return 'border-transparent bg-emerald-600 text-white';
    }

    if (status === 'returned_to_dse') {
        return 'border-transparent bg-destructive text-white';
    }

    if (status === 'submitted_to_dgss') {
        return 'border-transparent bg-sky-600 text-white';
    }

    return 'border-transparent bg-secondary text-secondary-foreground';
}

function firstErrorMessage(
    errors: Record<string, string | undefined>,
    fallback: string,
): string {
    const messages = Object.values(errors).filter(
        (message): message is string =>
            typeof message === 'string' && message.trim() !== '',
    );

    return messages[0] ?? fallback;
}

function MetaItem({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-lg border border-border bg-muted/20 px-3 py-2.5">
            <p className="text-xs text-muted-foreground">{label}</p>
            <p className="mt-1 text-sm font-medium">{value}</p>
        </div>
    );
}

function FeedbackMessage({ feedback }: { feedback: Feedback }) {
    const isError = feedback.tone === 'error';

    return (
        <div
            role={isError ? 'alert' : 'status'}
            className={`flex items-start gap-2 rounded-md border px-3 py-2 text-sm ${
                isError
                    ? 'border-destructive/40 bg-destructive/5 text-destructive'
                    : 'border-emerald-600/30 bg-emerald-50 text-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-300'
            }`}
        >
            {isError ? (
                <AlertCircle
                    className="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
            ) : (
                <CheckCircle2
                    className="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
            )}
            <span>{feedback.message}</span>
        </div>
    );
}

export function FinalReportWorkspace() {
    const { auth } = usePage().props;
    const user = auth.user;
    const isDse =
        user.role === 'admin' &&
        user.organizational_function === 'directeur_dse';
    const isDgss =
        user.role === 'admin' &&
        user.organizational_function === 'directeur_dgss';
    const isSuperadmin = user.role === 'superadmin';

    const [template, setTemplate] = useState<FinalReportTemplate | null>(null);
    const [report, setReport] = useState<FinalReport | null>(null);
    const [draft, setDraft] = useState<FinalReportData | null>(null);
    const draftRef = useRef<FinalReportData | null>(null);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [isDirty, setIsDirty] = useState(false);
    const [feedback, setFeedback] = useState<Feedback | null>(null);
    const [reviewComment, setReviewComment] = useState('');

    const currentRequest = useHttp<
        Record<string, never>,
        CurrentFinalReportResponse
    >({});
    const storeRequest = useHttp<
        SaveFinalReportPayload,
        ApiEnvelope<FinalReport>
    >({ data: {} as FinalReportData });
    const updateRequest = useHttp<
        SaveFinalReportPayload,
        ApiEnvelope<FinalReport>
    >({ data: {} as FinalReportData });
    const submitRequest = useHttp<
        Record<string, never>,
        ApiEnvelope<FinalReport>
    >({});
    const reviewRequest = useHttp<ReviewPayload, ApiEnvelope<FinalReport>>({
        decision: 'approve',
        comment: '',
    });

    const loadCurrent = useCallback(async (): Promise<void> => {
        setIsLoading(true);
        setLoadError('');
        setFeedback(null);

        try {
            await currentRequest.get(currentFinalReport.url(), {
                onSuccess: (response) => {
                    setTemplate(response.template);
                    setReport(response.data);

                    const nextDraft = hydrateFinalReportData(
                        response.template,
                        response.data?.data,
                    );
                    draftRef.current = nextDraft;
                    setDraft(nextDraft);
                    setIsDirty(false);
                },
                onError: () =>
                    setLoadError(
                        'Le rapport final ne peut pas être chargé pour le moment.',
                    ),
                onHttpException: () =>
                    setLoadError(
                        'Le rapport final ne peut pas être chargé pour le moment.',
                    ),
                onNetworkError: () =>
                    setLoadError(
                        'Connexion impossible. Vérifie le serveur puis réessaie.',
                    ),
            });
        } catch {
            setLoadError(
                'Le rapport final ne peut pas être chargé pour le moment.',
            );
        } finally {
            setIsLoading(false);
        }
    }, [currentRequest.get]);

    useEffect(() => {
        void loadCurrent();
    }, [loadCurrent]);

    const status = report?.status ?? null;
    const canEditDocument =
        isDse &&
        (status === null || status === 'draft' || status === 'returned_to_dse');
    const canReview = isDgss && status === 'submitted_to_dgss';

    const missingCount = useMemo(
        () => (draft && template ? missingValueCount(draft, template) : 0),
        [draft, template],
    );

    const latestReturnComment =
        report?.status === 'returned_to_dse'
            ? ([...report.events]
                  .reverse()
                  .find((event) => event.action === 'returned_to_dse')
                  ?.comment ?? null)
            : null;

    const isBusy =
        storeRequest.processing ||
        updateRequest.processing ||
        submitRequest.processing ||
        reviewRequest.processing;

    function applyReport(
        nextReport: FinalReport,
        currentTemplate: FinalReportTemplate,
    ): void {
        const hydrated = hydrateFinalReportData(
            currentTemplate,
            nextReport.data,
        );
        draftRef.current = hydrated;
        setReport(nextReport);
        setDraft(hydrated);
        setIsDirty(false);
    }

    function handleDataChange(
        updater: (current: FinalReportData) => FinalReportData,
    ): void {
        const current = draftRef.current;

        if (!current || !canEditDocument) {
            return;
        }

        const next = updater(current);
        draftRef.current = next;
        setDraft(next);
        setIsDirty(true);
        setFeedback(null);
    }

    async function persistDraft(): Promise<FinalReport | null> {
        const currentData = draftRef.current;

        if (!currentData || !template || !canEditDocument) {
            return null;
        }

        setFeedback(null);
        const outcome: { saved: FinalReport | null } = { saved: null };
        const payload: SaveFinalReportPayload = {
            data: currentData,
        };
        const callbacks = {
            onSuccess: (response: ApiEnvelope<FinalReport>) => {
                outcome.saved = response.data;
                applyReport(response.data, template);
                setFeedback({
                    tone: 'success',
                    message:
                        'Le brouillon du rapport final a été enregistré.',
                });
            },
            onError: (errors: Record<string, string>) =>
                setFeedback({
                    tone: 'error',
                    message: firstErrorMessage(
                        errors,
                        'Le brouillon du rapport final n’a pas pu être enregistré.',
                    ),
                }),
            onHttpException: () =>
                setFeedback({
                    tone: 'error',
                    message:
                        'Le brouillon du rapport final n’a pas pu être enregistré. Vérifie les valeurs saisies.',
                }),
            onNetworkError: () =>
                setFeedback({
                    tone: 'error',
                    message:
                        'Connexion impossible. Vérifie le serveur puis réessaie.',
                }),
        };

        try {
            if (report) {
                updateRequest.setData(payload);
                await updateRequest.put(
                    updateFinalReport.url(report.id),
                    callbacks,
                );
            } else {
                storeRequest.setData(payload);
                await storeRequest.post(storeFinalReport.url(), callbacks);
            }
        } catch {
            // L’erreur est déjà présentée à l’utilisateur via les callbacks.
        }

        return outcome.saved;
    }

    async function handleSubmit(): Promise<void> {
        if (!template || !canEditDocument) {
            return;
        }

        if (missingCount > 0) {
            setFeedback({
                tone: 'error',
                message: `Le rapport final est incomplet : ${missingCount} valeur(s) restent à renseigner avant sa transmission à la DGSS.`,
            });

            return;
        }

        let targetId = report?.id ?? null;

        if (!report || isDirty) {
            const saved = await persistDraft();

            if (!saved) {
                return;
            }

            targetId = saved.id;
        }

        if (targetId === null) {
            return;
        }

        try {
            await submitRequest.post(submitFinalReport.url(targetId), {
                onSuccess: (response) => {
                    applyReport(response.data, template);
                    setFeedback({
                        tone: 'success',
                        message:
                            'Le rapport final a été transmis à la DGSS pour vérification.',
                    });
                },
                onError: (errors) =>
                    setFeedback({
                        tone: 'error',
                        message: firstErrorMessage(
                            errors,
                            'Le rapport final n’a pas pu être transmis.',
                        ),
                    }),
                onHttpException: () =>
                    setFeedback({
                        tone: 'error',
                        message:
                            'Le rapport final n’a pas pu être transmis. Vérifie qu’il est complet.',
                    }),
                onNetworkError: () =>
                    setFeedback({
                        tone: 'error',
                        message:
                            'Connexion impossible. Vérifie le serveur puis réessaie.',
                    }),
            });
        } catch {
            // L’erreur est déjà présentée à l’utilisateur via les callbacks.
        }
    }

    async function handleReview(decision: 'approve' | 'return'): Promise<void> {
        if (!report || !template || !canReview) {
            return;
        }

        const comment = reviewComment.trim();

        if (decision === 'return' && comment === '') {
            setFeedback({
                tone: 'error',
                message:
                    'Un commentaire est obligatoire pour retourner le rapport à la DSE.',
            });

            return;
        }

        setFeedback(null);
        reviewRequest.setData({ decision, comment });

        try {
            await reviewRequest.post(reviewFinalReportByDgss.url(report.id), {
                onSuccess: (response) => {
                    applyReport(response.data, template);
                    setReviewComment('');
                    setFeedback({
                        tone: 'success',
                        message:
                            decision === 'approve'
                                ? 'Le rapport final a été approuvé par la DGSS.'
                                : 'Le rapport final a été retourné à la DSE pour correction.',
                    });
                },
                onError: (errors) =>
                    setFeedback({
                        tone: 'error',
                        message: firstErrorMessage(
                            errors,
                            'La décision n’a pas pu être enregistrée.',
                        ),
                    }),
                onHttpException: () =>
                    setFeedback({
                        tone: 'error',
                        message: 'La décision n’a pas pu être enregistrée.',
                    }),
                onNetworkError: () =>
                    setFeedback({
                        tone: 'error',
                        message:
                            'Connexion impossible. Vérifie le serveur puis réessaie.',
                    }),
            });
        } catch {
            // L’erreur est déjà présentée à l’utilisateur via les callbacks.
        }
    }

    const canSaveDraft = canEditDocument && (isDirty || report === null);

    return (
        <section className="flex flex-col gap-6 px-4 py-6">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h1 className="flex items-center gap-2 text-xl font-semibold tracking-tight sm:text-2xl">
                        <FileCheck2 className="size-5" aria-hidden="true" />
                        Rapport final
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Données scolaires{' '}
                        {template?.school_year ?? '2025-2026'} — saisie par la
                        DSE, contrôle et validation par la DGSS.
                    </p>
                </div>
                {report && (
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge className={statusBadgeClass(report.status)}>
                            {statusLabels[report.status]}
                        </Badge>
                        <Badge variant="outline">
                            Année scolaire {report.school_year}
                        </Badge>
                    </div>
                )}
            </div>

            {isLoading && (
                <Card>
                    <CardContent className="flex items-center gap-3 py-10 text-sm text-muted-foreground">
                        <Spinner />
                        Chargement du rapport final…
                    </CardContent>
                </Card>
            )}

            {!isLoading && loadError && (
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <AlertCircle
                                className="size-4 text-destructive"
                                aria-hidden="true"
                            />
                            Chargement impossible
                        </CardTitle>
                        <CardDescription>{loadError}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => void loadCurrent()}
                        >
                            <RefreshCw aria-hidden="true" />
                            Réessayer
                        </Button>
                    </CardContent>
                </Card>
            )}

            {!isLoading && !loadError && template && draft && (
                <>
                    {report?.status === 'returned_to_dse' &&
                        latestReturnComment && (
                            <div
                                role="alert"
                                className="flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/5 px-4 py-3 text-sm text-destructive"
                            >
                                <RotateCcw
                                    className="mt-0.5 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <div>
                                    <p className="font-medium">
                                        Rapport retourné par la DGSS pour
                                        correction
                                    </p>
                                    <p className="mt-0.5">
                                        {latestReturnComment}
                                    </p>
                                </div>
                            </div>
                        )}

                    {report?.status === 'approved' && (
                        <div
                            role="status"
                            className="flex items-start gap-2 rounded-lg border border-emerald-600/30 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-300"
                        >
                            <ShieldCheck
                                className="mt-0.5 size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <div>
                                <p className="font-medium">
                                    Rapport final approuvé par la DGSS
                                </p>
                                <p className="mt-0.5">
                                    Le document est validé et n’est plus
                                    modifiable.
                                </p>
                            </div>
                        </div>
                    )}

                    {(report || canEditDocument) && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Suivi du rapport
                            </CardTitle>
                            <CardDescription>
                                {isDse
                                    ? 'La DSE renseigne les valeurs du document, enregistre le brouillon puis le transmet à la DGSS lorsque toutes les rubriques sont complètes.'
                                    : isDgss
                                      ? 'La DGSS vérifie le rapport transmis par la DSE puis l’approuve ou le retourne pour correction.'
                                      : 'Consultation en lecture seule du rapport final.'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4">
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <MetaItem
                                    label="Statut"
                                    value={
                                        report
                                            ? statusLabels[report.status]
                                            : 'Brouillon non enregistré'
                                    }
                                />
                                <MetaItem
                                    label="Créé par"
                                    value={
                                        report
                                            ? report.creator.name
                                            : isDse
                                              ? user.name
                                              : '—'
                                    }
                                />
                                <MetaItem
                                    label="Dernière mise à jour"
                                    value={
                                        report
                                            ? formatDateTime(report.updated_at)
                                            : '—'
                                    }
                                />
                                <MetaItem
                                    label="Complétude"
                                    value={
                                        missingCount === 0
                                            ? 'Toutes les valeurs sont renseignées'
                                            : `${missingCount.toLocaleString('fr-FR')} valeur(s) à renseigner`
                                    }
                                />
                            </div>

                            {canEditDocument && (
                                <div className="flex flex-col gap-3 rounded-lg border border-border p-4">
                                    <div className="flex flex-col gap-1">
                                        <p className="text-sm font-medium">
                                            Saisie et transmission DSE
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {missingCount > 0
                                                ? `Il reste ${missingCount.toLocaleString('fr-FR')} valeur(s) à renseigner avant de pouvoir transmettre le rapport à la DGSS.`
                                                : 'Toutes les valeurs sont renseignées. Tu peux transmettre le rapport à la DGSS.'}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={!canSaveDraft || isBusy}
                                            onClick={() => void persistDraft()}
                                        >
                                            {storeRequest.processing ||
                                            updateRequest.processing ? (
                                                <Spinner />
                                            ) : (
                                                <Save aria-hidden="true" />
                                            )}
                                            Enregistrer le brouillon
                                        </Button>
                                        <Button
                                            type="button"
                                            disabled={
                                                missingCount > 0 || isBusy
                                            }
                                            onClick={() => void handleSubmit()}
                                        >
                                            {submitRequest.processing ? (
                                                <Spinner />
                                            ) : (
                                                <Send aria-hidden="true" />
                                            )}
                                            Transmettre à la DGSS
                                        </Button>
                                    </div>
                                </div>
                            )}

                            {isDse && !canEditDocument && report && (
                                <div className="flex items-start gap-2 rounded-lg border border-border bg-muted/20 px-4 py-3 text-sm text-muted-foreground">
                                    <Lock
                                        className="mt-0.5 size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <p>
                                        {report.status === 'submitted_to_dgss'
                                            ? 'Le rapport est en attente de vérification par la DGSS. Il n’est plus modifiable.'
                                            : 'Le rapport final a été approuvé par la DGSS. Il n’est plus modifiable.'}
                                    </p>
                                </div>
                            )}

                            {canReview && report && (
                                <div className="flex flex-col gap-3 rounded-lg border border-border p-4">
                                    <div className="flex flex-col gap-1">
                                        <Label htmlFor="final-report-review-comment">
                                            Décision de la DGSS
                                        </Label>
                                        <p className="text-sm text-muted-foreground">
                                            Vérifie les informations du document
                                            puis approuve le rapport ou
                                            retourne-le à la DSE. Un commentaire
                                            est obligatoire pour un retour pour
                                            correction.
                                        </p>
                                    </div>
                                    <textarea
                                        id="final-report-review-comment"
                                        value={reviewComment}
                                        maxLength={5000}
                                        rows={3}
                                        placeholder="Commentaire à l’attention de la DSE (obligatoire en cas de retour pour correction)"
                                        onChange={(event) =>
                                            setReviewComment(event.target.value)
                                        }
                                        className="min-h-20 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                    />
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button
                                            type="button"
                                            disabled={isBusy}
                                            onClick={() =>
                                                void handleReview('approve')
                                            }
                                        >
                                            {reviewRequest.processing ? (
                                                <Spinner />
                                            ) : (
                                                <CheckCircle2
                                                    aria-hidden="true"
                                                />
                                            )}
                                            Approuver le rapport
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="destructive"
                                            disabled={
                                                isBusy ||
                                                reviewComment.trim() === ''
                                            }
                                            onClick={() =>
                                                void handleReview('return')
                                            }
                                        >
                                            <RotateCcw aria-hidden="true" />
                                            Retourner pour correction
                                        </Button>
                                    </div>
                                </div>
                            )}

                            {isDgss && report && !canReview && (
                                <div className="flex items-start gap-2 rounded-lg border border-border bg-muted/20 px-4 py-3 text-sm text-muted-foreground">
                                    <Lock
                                        className="mt-0.5 size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <p>
                                        {report.status === 'returned_to_dse'
                                            ? 'Ce rapport a été retourné à la DSE pour correction. Il pourra de nouveau être vérifié après sa nouvelle transmission.'
                                            : 'Ce rapport a déjà été approuvé par la DGSS.'}
                                    </p>
                                </div>
                            )}

                            {isSuperadmin && (
                                <div className="flex items-start gap-2 rounded-lg border border-border bg-muted/20 px-4 py-3 text-sm text-muted-foreground">
                                    <Lock
                                        className="mt-0.5 size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <p>
                                        Consultation en lecture seule. La saisie
                                        est réservée à la DSE et la validation à
                                        la DGSS.
                                    </p>
                                </div>
                            )}

                            {feedback && (
                                <FeedbackMessage feedback={feedback} />
                            )}
                        </CardContent>
                    </Card>
                    )}

                    {!report && !canEditDocument ? (
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    Aucun rapport final disponible
                                </CardTitle>
                                <CardDescription>
                                    {isDgss
                                        ? 'La DSE n’a pas encore transmis le rapport final pour l’année scolaire en cours. Il apparaîtra ici dès sa transmission.'
                                        : 'La DSE n’a pas encore créé le rapport final pour l’année scolaire en cours.'}
                                </CardDescription>
                            </CardHeader>
                        </Card>
                    ) : (
                        <>
                            <section
                                aria-label="Document du rapport final"
                                className="flex flex-col gap-4"
                            >
                                <FinalReportDocument
                                    template={template}
                                    data={draft}
                                    editable={canEditDocument}
                                    onDataChange={handleDataChange}
                                />
                            </section>

                            {report && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="flex items-center gap-2 text-base">
                                            <History
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            Historique du rapport
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        {report.events.length > 0 ? (
                                            <ol className="flex flex-col gap-3">
                                                {report.events.map((event) => (
                                                    <li
                                                        key={event.id}
                                                        className="flex flex-col gap-1 border-b border-border pb-3 last:border-0 last:pb-0 sm:flex-row sm:items-start sm:justify-between sm:gap-4"
                                                    >
                                                        <div>
                                                            <p className="text-sm font-medium">
                                                                {eventActionLabels[
                                                                    event
                                                                        .action
                                                                ] ??
                                                                    event.action}
                                                            </p>
                                                            <p className="text-xs text-muted-foreground">
                                                                Par{' '}
                                                                {
                                                                    event.actor
                                                                        .name
                                                                }
                                                                {event.comment
                                                                    ? ` — ${event.comment}`
                                                                    : ''}
                                                            </p>
                                                        </div>
                                                        <p className="text-xs whitespace-nowrap text-muted-foreground">
                                                            {formatDateTime(
                                                                event.created_at,
                                                            )}
                                                        </p>
                                                    </li>
                                                ))}
                                            </ol>
                                        ) : (
                                            <p className="text-sm text-muted-foreground">
                                                Aucun événement enregistré pour
                                                le moment.
                                            </p>
                                        )}
                                    </CardContent>
                                </Card>
                            )}
                        </>
                    )}
                </>
            )}
        </section>
    );
}
