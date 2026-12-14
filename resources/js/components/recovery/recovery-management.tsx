import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { useHttp } from '@inertiajs/react';
import {
    Check,
    ChevronLeft,
    ChevronRight,
    RefreshCw,
    RotateCw,
    ShieldAlert,
    X,
} from 'lucide-react';
import {
    cancel as cancelAccountRecovery,
    index as accountRecoveryIndex,
    resendContactVerification,
    review as reviewAccountRecovery,
} from '@/actions/App/Http/Controllers/Api/AccountRecoveryController';
import {
    index as twoFactorRecoveryIndex,
    review as reviewTwoFactorRecovery,
} from '@/actions/App/Http/Controllers/Api/TwoFactorRecoveryController';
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

type AccountRecoveryStatus =
    | 'pending_review'
    | 'awaiting_contact_verification'
    | 'completed'
    | 'rejected'
    | 'cancelled';

type TwoFactorRecoveryStatus =
    | 'pending_review'
    | 'awaiting_confirmation'
    | 'completed'
    | 'rejected';

type RecoveryUser = {
    id: number;
    name: string;
    email: string;
    role?: string;
    organizational_function?: string | null;
};

type AccountRecoveryRequest = {
    id: number;
    requester_name: string;
    account_email: string;
    contact_email: string;
    reason: string;
    status: AccountRecoveryStatus;
    expires_at: string;
    contact_verification_expires_at: string | null;
    created_at: string;
    review_comment: string | null;
    cancellation_comment: string | null;
    user: RecoveryUser;
};

type TwoFactorRecoveryRequest = {
    id: number;
    account_email: string;
    reason: string;
    status: TwoFactorRecoveryStatus;
    expires_at: string;
    confirmation_expires_at: string | null;
    created_at: string;
    review_comment: string | null;
    user: RecoveryUser;
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
};

type ApiMessage = { message: string };

type ReviewPayload = {
    decision: 'approve' | 'reject';
    review_comment: string;
};

type CancelPayload = { cancellation_comment: string };

const accountStatusLabels: Record<AccountRecoveryStatus, string> = {
    pending_review: 'À examiner',
    awaiting_contact_verification: 'En attente de vérification du contact',
    completed: 'Terminée',
    rejected: 'Rejetée',
    cancelled: 'Annulée',
};

const twoFactorStatusLabels: Record<TwoFactorRecoveryStatus, string> = {
    pending_review: 'À examiner',
    awaiting_confirmation: 'En attente de confirmation',
    completed: 'Terminée',
    rejected: 'Rejetée',
};

function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat('fr-FR', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

function statusVariant(
    status: string,
): 'default' | 'secondary' | 'destructive' {
    if (status === 'rejected' || status === 'cancelled') {
        return 'destructive';
    }

    return status === 'pending_review' ? 'secondary' : 'default';
}

function validationMessage(
    errors: Record<string, unknown>,
    fields: string[],
    fallback: string,
): string {
    for (const field of fields) {
        const value = errors[field];
        if (typeof value === 'string') {
            return value;
        }
        if (Array.isArray(value) && typeof value[0] === 'string') {
            return value[0];
        }
    }

    return fallback;
}

function errorCallbacks(
    setError: (message: string) => void,
    fallback: string,
    fields: string[],
) {
    return {
        onError: (errors: Record<string, unknown>) =>
            setError(validationMessage(errors, fields, fallback)),
        onHttpException: () => setError(fallback),
        onNetworkError: () =>
            setError('Connexion impossible. Vérifie le serveur puis réessaie.'),
    };
}

function RecoveryPagination({
    page,
    processing,
    onChange,
}: {
    page: Pick<Paginated<unknown>, 'current_page' | 'last_page'>;
    processing: boolean;
    onChange: (page: number) => void;
}) {
    if (page.last_page <= 1) {
        return null;
    }

    return (
        <div className="flex items-center justify-between gap-3 border-t pt-4">
            <p className="text-sm text-muted-foreground">
                Page {page.current_page} sur {page.last_page}
            </p>
            <div className="flex gap-2">
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    disabled={processing || page.current_page <= 1}
                    onClick={() => onChange(page.current_page - 1)}
                >
                    <ChevronLeft /> Précédent
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    disabled={processing || page.current_page >= page.last_page}
                    onClick={() => onChange(page.current_page + 1)}
                >
                    Suivant <ChevronRight />
                </Button>
            </div>
        </div>
    );
}

function AccountRecoveryCard({
    request,
    onComplete,
}: {
    request: AccountRecoveryRequest;
    onComplete: (message: string, section: 'account') => void;
}) {
    const [error, setError] = useState('');
    const review = useHttp<ReviewPayload, ApiMessage>({
        decision: 'approve',
        review_comment: '',
    });
    const cancel = useHttp<CancelPayload, ApiMessage>({
        cancellation_comment: '',
    });
    const resend = useHttp<Record<string, never>, ApiMessage>({});
    const canReview = request.status === 'pending_review';
    const canManageContact = request.status === 'awaiting_contact_verification';

    function submitReview(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        setError('');
        void review.post(reviewAccountRecovery.url(request.id), {
            onSuccess: (response) => onComplete(response.message, 'account'),
            ...errorCallbacks(
                setError,
                'La décision n’a pas pu être enregistrée.',
                ['decision', 'review_comment'],
            ),
        });
    }

    function submitCancellation(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        setError('');
        void cancel.post(cancelAccountRecovery.url(request.id), {
            onSuccess: (response) => onComplete(response.message, 'account'),
            ...errorCallbacks(
                setError,
                'La demande ne peut pas être annulée.',
                ['cancellation_comment'],
            ),
        });
    }

    function resendVerification(): void {
        setError('');
        void resend.post(resendContactVerification.url(request.id), {
            onSuccess: (response) => onComplete(response.message, 'account'),
            ...errorCallbacks(
                setError,
                'Le lien de vérification n’a pas pu être renvoyé.',
                [],
            ),
        });
    }

    return (
        <article className="flex flex-col gap-4 rounded-lg border p-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex flex-col gap-1">
                    <h3 className="font-semibold">{request.user.name}</h3>
                    <p className="text-sm text-muted-foreground">
                        Demandeur : {request.requester_name}
                    </p>
                </div>
                <Badge variant={statusVariant(request.status)}>
                    {accountStatusLabels[request.status]}
                </Badge>
            </div>

            <dl className="grid gap-3 text-sm sm:grid-cols-2">
                <div>
                    <dt className="font-medium">Compte concerné</dt>
                    <dd className="break-all text-muted-foreground">
                        {request.account_email}
                    </dd>
                </div>
                <div>
                    <dt className="font-medium">Nouveau contact</dt>
                    <dd className="break-all text-muted-foreground">
                        {request.contact_email}
                    </dd>
                </div>
                <div>
                    <dt className="font-medium">Reçue le</dt>
                    <dd className="text-muted-foreground">
                        {formatDate(request.created_at)}
                    </dd>
                </div>
                <div>
                    <dt className="font-medium">Expiration de la demande</dt>
                    <dd className="text-muted-foreground">
                        {formatDate(request.expires_at)}
                    </dd>
                </div>
            </dl>

            <div className="flex flex-col gap-1">
                <h4 className="text-sm font-medium">Motif communiqué</h4>
                <p className="text-sm whitespace-pre-wrap text-muted-foreground">
                    {request.reason}
                </p>
            </div>

            {request.review_comment && (
                <p className="text-sm text-muted-foreground">
                    Commentaire de décision : {request.review_comment}
                </p>
            )}
            {request.cancellation_comment && (
                <p className="text-sm text-muted-foreground">
                    Motif d’annulation : {request.cancellation_comment}
                </p>
            )}
            {canManageContact && request.contact_verification_expires_at && (
                <p className="text-sm text-muted-foreground">
                    Expiration du lien de vérification :{' '}
                    {formatDate(request.contact_verification_expires_at)}
                </p>
            )}

            {canReview && (
                <form
                    className="flex flex-col gap-3 border-t pt-4"
                    onSubmit={submitReview}
                >
                    <div className="flex flex-col gap-2">
                        <Label htmlFor={`account-decision-${request.id}`}>
                            Décision
                        </Label>
                        <select
                            id={`account-decision-${request.id}`}
                            className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 sm:max-w-xs"
                            value={review.data.decision}
                            onChange={(event) =>
                                review.setData(
                                    'decision',
                                    event.target.value === 'reject'
                                        ? 'reject'
                                        : 'approve',
                                )
                            }
                        >
                            <option value="approve">Approuver</option>
                            <option value="reject">Rejeter</option>
                        </select>
                        <Label htmlFor={`account-review-${request.id}`}>
                            Commentaire obligatoire (10 à 1 000 caractères)
                        </Label>
                        <textarea
                            id={`account-review-${request.id}`}
                            className="min-h-24 rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            value={review.data.review_comment}
                            minLength={10}
                            maxLength={1000}
                            required
                            onChange={(event) =>
                                review.setData(
                                    'review_comment',
                                    event.target.value,
                                )
                            }
                        />
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            disabled={
                                review.processing ||
                                review.data.review_comment.trim().length < 10
                            }
                        >
                            {review.data.decision === 'approve' ? (
                                <>
                                    <Check /> Approuver la demande
                                </>
                            ) : (
                                <>
                                    <X /> Rejeter la demande
                                </>
                            )}
                        </Button>
                    </div>
                </form>
            )}

            {canManageContact && (
                <div className="flex flex-col gap-4 border-t pt-4">
                    <Button
                        type="button"
                        variant="outline"
                        className="self-start"
                        disabled={resend.processing || cancel.processing}
                        onClick={resendVerification}
                    >
                        <RotateCw /> Renvoyer le lien de vérification
                    </Button>
                    <form
                        className="flex flex-col gap-3"
                        onSubmit={submitCancellation}
                    >
                        <div className="flex flex-col gap-2">
                            <Label htmlFor={`account-cancel-${request.id}`}>
                                Motif d’annulation (10 à 1 000 caractères)
                            </Label>
                            <textarea
                                id={`account-cancel-${request.id}`}
                                className="min-h-20 rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                value={cancel.data.cancellation_comment}
                                minLength={10}
                                maxLength={1000}
                                required
                                onChange={(event) =>
                                    cancel.setData(
                                        'cancellation_comment',
                                        event.target.value,
                                    )
                                }
                            />
                        </div>
                        <Button
                            type="submit"
                            variant="destructive"
                            className="self-start"
                            disabled={
                                cancel.processing ||
                                resend.processing ||
                                cancel.data.cancellation_comment.trim().length <
                                    10
                            }
                        >
                            <X /> Annuler la demande
                        </Button>
                    </form>
                </div>
            )}

            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </article>
    );
}

function TwoFactorRecoveryCard({
    request,
    onComplete,
}: {
    request: TwoFactorRecoveryRequest;
    onComplete: (message: string, section: 'two-factor') => void;
}) {
    const [error, setError] = useState('');
    const review = useHttp<ReviewPayload, ApiMessage>({
        decision: 'approve',
        review_comment: '',
    });
    const canReview = request.status === 'pending_review';

    function submitReview(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        setError('');
        void review.post(reviewTwoFactorRecovery.url(request.id), {
            onSuccess: (response) => onComplete(response.message, 'two-factor'),
            ...errorCallbacks(
                setError,
                'La décision n’a pas pu être enregistrée.',
                ['decision', 'review_comment'],
            ),
        });
    }

    return (
        <article className="flex flex-col gap-4 rounded-lg border p-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex flex-col gap-1">
                    <h3 className="font-semibold">{request.user.name}</h3>
                    <p className="text-sm break-all text-muted-foreground">
                        {request.account_email}
                    </p>
                </div>
                <Badge variant={statusVariant(request.status)}>
                    {twoFactorStatusLabels[request.status]}
                </Badge>
            </div>

            <dl className="grid gap-3 text-sm sm:grid-cols-2">
                <div>
                    <dt className="font-medium">Reçue le</dt>
                    <dd className="text-muted-foreground">
                        {formatDate(request.created_at)}
                    </dd>
                </div>
                <div>
                    <dt className="font-medium">Expiration de la demande</dt>
                    <dd className="text-muted-foreground">
                        {formatDate(request.expires_at)}
                    </dd>
                </div>
            </dl>

            <div className="flex flex-col gap-1">
                <h4 className="text-sm font-medium">Motif communiqué</h4>
                <p className="text-sm whitespace-pre-wrap text-muted-foreground">
                    {request.reason}
                </p>
            </div>

            {request.review_comment && (
                <p className="text-sm text-muted-foreground">
                    Commentaire de décision : {request.review_comment}
                </p>
            )}
            {request.status === 'awaiting_confirmation' &&
                request.confirmation_expires_at && (
                    <p className="text-sm text-muted-foreground">
                        Expiration du lien de confirmation :{' '}
                        {formatDate(request.confirmation_expires_at)}
                    </p>
                )}

            {canReview && (
                <form
                    className="flex flex-col gap-3 border-t pt-4"
                    onSubmit={submitReview}
                >
                    <div className="flex flex-col gap-2">
                        <Label htmlFor={`two-factor-decision-${request.id}`}>
                            Décision
                        </Label>
                        <select
                            id={`two-factor-decision-${request.id}`}
                            className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 sm:max-w-xs"
                            value={review.data.decision}
                            onChange={(event) =>
                                review.setData(
                                    'decision',
                                    event.target.value === 'reject'
                                        ? 'reject'
                                        : 'approve',
                                )
                            }
                        >
                            <option value="approve">Approuver</option>
                            <option value="reject">Rejeter</option>
                        </select>
                        <Label htmlFor={`two-factor-review-${request.id}`}>
                            Commentaire (obligatoire en cas de rejet)
                        </Label>
                        <textarea
                            id={`two-factor-review-${request.id}`}
                            className="min-h-24 rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            value={review.data.review_comment}
                            maxLength={1000}
                            required={review.data.decision === 'reject'}
                            onChange={(event) =>
                                review.setData(
                                    'review_comment',
                                    event.target.value,
                                )
                            }
                        />
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            disabled={
                                review.processing ||
                                (review.data.decision === 'reject' &&
                                    !review.data.review_comment.trim())
                            }
                        >
                            {review.data.decision === 'approve' ? (
                                <>
                                    <Check /> Approuver et envoyer le lien
                                </>
                            ) : (
                                <>
                                    <X /> Rejeter la demande
                                </>
                            )}
                        </Button>
                    </div>
                </form>
            )}

            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </article>
    );
}

export function RecoveryManagement() {
    const [activeTab, setActiveTab] = useState<'account' | 'two-factor'>(
        'account',
    );
    const [accountStatus, setAccountStatus] =
        useState<AccountRecoveryStatus>('pending_review');
    const [twoFactorStatus, setTwoFactorStatus] =
        useState<TwoFactorRecoveryStatus>('pending_review');
    const [accountPage, setAccountPage] = useState(1);
    const [twoFactorPage, setTwoFactorPage] = useState(1);
    const [accountError, setAccountError] = useState('');
    const [twoFactorError, setTwoFactorError] = useState('');
    const [notice, setNotice] = useState('');

    const accountList = useHttp<
        Record<string, string | number>,
        Paginated<AccountRecoveryRequest>
    >({});
    const twoFactorList = useHttp<
        Record<string, string | number>,
        Paginated<TwoFactorRecoveryRequest>
    >({});

    const loadAccountRequests = useCallback(
        async (page: number, status: AccountRecoveryStatus) => {
            setAccountError('');
            await accountList.get(
                accountRecoveryIndex.url({
                    query: { page, per_page: 20, status },
                }),
                {
                    onHttpException: () =>
                        setAccountError(
                            'Les demandes de récupération de compte ne peuvent pas être chargées.',
                        ),
                    onNetworkError: () =>
                        setAccountError(
                            'Connexion impossible. Vérifie le serveur puis réessaie.',
                        ),
                },
            );
        },
        [accountList.get],
    );

    const loadTwoFactorRequests = useCallback(
        async (page: number, status: TwoFactorRecoveryStatus) => {
            setTwoFactorError('');
            await twoFactorList.get(
                twoFactorRecoveryIndex.url({
                    query: { page, per_page: 20, status },
                }),
                {
                    onHttpException: () =>
                        setTwoFactorError(
                            'Les demandes de récupération 2FA ne peuvent pas être chargées.',
                        ),
                    onNetworkError: () =>
                        setTwoFactorError(
                            'Connexion impossible. Vérifie le serveur puis réessaie.',
                        ),
                },
            );
        },
        [twoFactorList.get],
    );

    useEffect(() => {
        void loadAccountRequests(1, accountStatus);
        void loadTwoFactorRequests(1, twoFactorStatus);
    }, [loadAccountRequests, loadTwoFactorRequests]);

    function refreshActiveList(): void {
        if (activeTab === 'account') {
            void loadAccountRequests(accountPage, accountStatus);
        } else {
            void loadTwoFactorRequests(twoFactorPage, twoFactorStatus);
        }
    }

    function handleActionComplete(
        message: string,
        section: 'account' | 'two-factor',
    ): void {
        setNotice(message);
        if (section === 'account') {
            void loadAccountRequests(accountPage, accountStatus);
        } else {
            void loadTwoFactorRequests(twoFactorPage, twoFactorStatus);
        }
    }

    return (
        <section
            id="account-recovery"
            className="flex scroll-mt-6 flex-col gap-4"
        >
            <Card>
                <CardHeader>
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="flex flex-col gap-2">
                            <CardTitle className="flex items-center gap-2">
                                <ShieldAlert className="size-5" />
                                Récupération des accès
                            </CardTitle>
                            <CardDescription>
                                Examine les demandes des comptes et les demandes
                                de réinitialisation de la double
                                authentification. Vérifie toujours l’identité
                                hors plateforme avant toute approbation.
                            </CardDescription>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={
                                activeTab === 'account'
                                    ? accountList.processing
                                    : twoFactorList.processing
                            }
                            onClick={refreshActiveList}
                        >
                            <RefreshCw /> Actualiser
                        </Button>
                    </div>
                </CardHeader>
                <CardContent className="flex flex-col gap-5">
                    <div
                        className="flex flex-wrap gap-2 border-b pb-3"
                        aria-label="Types de demandes de récupération"
                    >
                        <Button
                            type="button"
                            aria-pressed={activeTab === 'account'}
                            variant={
                                activeTab === 'account' ? 'default' : 'outline'
                            }
                            onClick={() => {
                                setActiveTab('account');
                                setNotice('');
                            }}
                        >
                            Récupération de compte
                        </Button>
                        <Button
                            type="button"
                            aria-pressed={activeTab === 'two-factor'}
                            variant={
                                activeTab === 'two-factor'
                                    ? 'default'
                                    : 'outline'
                            }
                            onClick={() => {
                                setActiveTab('two-factor');
                                setNotice('');
                            }}
                        >
                            Réinitialisation 2FA
                        </Button>
                    </div>

                    {notice && (
                        <p
                            role="status"
                            className="rounded-md border border-primary/30 bg-primary/5 p-3 text-sm"
                        >
                            {notice}
                        </p>
                    )}

                    {activeTab === 'account' ? (
                        <div className="flex flex-col gap-4">
                            <div className="flex flex-col gap-2 sm:max-w-xs">
                                <Label htmlFor="account-recovery-status">
                                    Filtrer par état
                                </Label>
                                <select
                                    id="account-recovery-status"
                                    className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                    value={accountStatus}
                                    onChange={(event) => {
                                        const status = event.target
                                            .value as AccountRecoveryStatus;
                                        setAccountStatus(status);
                                        setAccountPage(1);
                                        void loadAccountRequests(1, status);
                                    }}
                                >
                                    {Object.entries(accountStatusLabels).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </div>
                            {accountError && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {accountError}
                                </p>
                            )}
                            {accountList.processing && !accountList.response ? (
                                <p className="text-sm text-muted-foreground">
                                    Chargement des demandes…
                                </p>
                            ) : accountList.response?.data.length ? (
                                <>
                                    <p className="text-sm text-muted-foreground">
                                        {accountList.response.total} demande(s)
                                        pour cet état.
                                    </p>
                                    <div className="flex flex-col gap-4">
                                        {accountList.response.data.map(
                                            (request) => (
                                                <AccountRecoveryCard
                                                    key={request.id}
                                                    request={request}
                                                    onComplete={
                                                        handleActionComplete
                                                    }
                                                />
                                            ),
                                        )}
                                    </div>
                                    <RecoveryPagination
                                        page={accountList.response}
                                        processing={accountList.processing}
                                        onChange={(page) => {
                                            setAccountPage(page);
                                            void loadAccountRequests(
                                                page,
                                                accountStatus,
                                            );
                                        }}
                                    />
                                </>
                            ) : (
                                <p className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground">
                                    Aucune demande de récupération de compte
                                    pour cet état.
                                </p>
                            )}
                        </div>
                    ) : (
                        <div className="flex flex-col gap-4">
                            <div className="flex flex-col gap-2 sm:max-w-xs">
                                <Label htmlFor="two-factor-recovery-status">
                                    Filtrer par état
                                </Label>
                                <select
                                    id="two-factor-recovery-status"
                                    className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                    value={twoFactorStatus}
                                    onChange={(event) => {
                                        const status = event.target
                                            .value as TwoFactorRecoveryStatus;
                                        setTwoFactorStatus(status);
                                        setTwoFactorPage(1);
                                        void loadTwoFactorRequests(1, status);
                                    }}
                                >
                                    {Object.entries(twoFactorStatusLabels).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </div>
                            {twoFactorError && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {twoFactorError}
                                </p>
                            )}
                            {twoFactorList.processing &&
                            !twoFactorList.response ? (
                                <p className="text-sm text-muted-foreground">
                                    Chargement des demandes…
                                </p>
                            ) : twoFactorList.response?.data.length ? (
                                <>
                                    <p className="text-sm text-muted-foreground">
                                        {twoFactorList.response.total}{' '}
                                        demande(s) pour cet état.
                                    </p>
                                    <div className="flex flex-col gap-4">
                                        {twoFactorList.response.data.map(
                                            (request) => (
                                                <TwoFactorRecoveryCard
                                                    key={request.id}
                                                    request={request}
                                                    onComplete={
                                                        handleActionComplete
                                                    }
                                                />
                                            ),
                                        )}
                                    </div>
                                    <RecoveryPagination
                                        page={twoFactorList.response}
                                        processing={twoFactorList.processing}
                                        onChange={(page) => {
                                            setTwoFactorPage(page);
                                            void loadTwoFactorRequests(
                                                page,
                                                twoFactorStatus,
                                            );
                                        }}
                                    />
                                </>
                            ) : (
                                <p className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground">
                                    Aucune demande de réinitialisation 2FA pour
                                    cet état.
                                </p>
                            )}
                        </div>
                    )}
                </CardContent>
            </Card>
        </section>
    );
}
