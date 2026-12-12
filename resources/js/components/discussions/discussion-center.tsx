import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { useHttp, usePage } from '@inertiajs/react';
import { MessageCircle, RefreshCw, Send, UsersRound } from 'lucide-react';
import {
    index as discussionsIndex,
    participants as discussionParticipants,
    show as showDiscussion,
    store as createDiscussion,
    storeMessage,
} from '@/actions/App/Http/Controllers/Api/DiscussionController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { UserRole } from '@/types/auth';

type Participant = {
    id: number;
    name: string;
    role: 'admin' | 'agent';
};

type Message = {
    id: number;
    body: string;
    created_at: string;
    sender: Participant;
};

type Discussion = {
    id: number;
    subject: string;
    created_by: number;
    creator: Participant;
    participants: Participant[];
    messages_count: number;
    updated_at: string;
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
};

type DiscussionDetails = {
    discussion: Discussion;
    messages: Paginated<Message>;
};

type ApiEnvelope<T> = { data: T };

type CreateDiscussionPayload = {
    subject: string;
    participant_ids: number[];
    message: string;
};

const roleLabels: Record<UserRole, string> = {
    superadmin: 'Superadministrateur',
    admin: 'Administrateur',
    agent: 'Agent',
    usager: 'Usager',
};

function displayDate(value: string): string {
    return new Date(value).toLocaleString('fr-FR', {
        dateStyle: 'short',
        timeStyle: 'short',
    });
}

export function DiscussionCenter() {
    const { auth } = usePage().props;
    const [participantSearch, setParticipantSearch] = useState('');
    const [selectedParticipants, setSelectedParticipants] = useState<
        Participant[]
    >([]);
    const [selectedDiscussionId, setSelectedDiscussionId] = useState<
        number | null
    >(null);
    const [createError, setCreateError] = useState('');
    const [directoryError, setDirectoryError] = useState('');
    const [listError, setListError] = useState('');
    const [detailError, setDetailError] = useState('');
    const [messageError, setMessageError] = useState('');
    const [notice, setNotice] = useState('');

    const discussionList = useHttp<
        Record<string, never>,
        Paginated<Discussion>
    >({});
    const participantList = useHttp<
        Record<string, never>,
        Paginated<Participant>
    >({});
    const detailRequest = useHttp<
        Record<string, never>,
        ApiEnvelope<DiscussionDetails>
    >({});
    const createRequest = useHttp<
        CreateDiscussionPayload,
        ApiEnvelope<Discussion>
    >({ subject: '', participant_ids: [], message: '' });
    const messageRequest = useHttp<{ body: string }, ApiEnvelope<Message>>({
        body: '',
    });

    const loadDiscussions = useCallback(
        async (page = 1) => {
            setListError('');
            await discussionList.get(
                discussionsIndex.url({ query: { page, per_page: 20 } }),
                {
                    onHttpException: () =>
                        setListError(
                            'La liste des discussions ne peut pas être chargée.',
                        ),
                    onNetworkError: () =>
                        setListError(
                            'Connexion impossible. Réessaie dans quelques instants.',
                        ),
                },
            );
        },
        [discussionList.get],
    );

    const loadParticipants = useCallback(
        async (page = 1, search = '') => {
            setDirectoryError('');
            await participantList.get(
                discussionParticipants.url({
                    query: { page, per_page: 20, search },
                }),
                {
                    onHttpException: () =>
                        setDirectoryError(
                            'Les interlocuteurs disponibles ne peuvent pas être chargés.',
                        ),
                    onNetworkError: () =>
                        setDirectoryError(
                            'Connexion impossible. Réessaie dans quelques instants.',
                        ),
                },
            );
        },
        [participantList.get],
    );

    const loadDiscussionDetails = useCallback(
        async (discussionId: number, page = 1) => {
            setSelectedDiscussionId(discussionId);
            setDetailError('');
            await detailRequest.get(
                showDiscussion.url(discussionId, { query: { page } }),
                {
                    onSuccess: (response) => {
                        if (
                            page === 1 &&
                            response.data.messages.last_page > 1
                        ) {
                            void loadDiscussionDetails(
                                discussionId,
                                response.data.messages.last_page,
                            );
                        }
                    },
                    onHttpException: () =>
                        setDetailError(
                            'Cette discussion ne peut pas être affichée.',
                        ),
                    onNetworkError: () =>
                        setDetailError(
                            'Connexion impossible. Réessaie dans quelques instants.',
                        ),
                },
            );
        },
        [detailRequest.get],
    );

    useEffect(() => {
        void loadDiscussions(1);
        void loadParticipants(1);
    }, [loadDiscussions, loadParticipants]);

    function toggleParticipant(
        participant: Participant,
        checked: boolean,
    ): void {
        setSelectedParticipants((current) =>
            checked
                ? current.some((item) => item.id === participant.id)
                    ? current
                    : [...current, participant]
                : current.filter((item) => item.id !== participant.id),
        );
    }

    function submitDiscussion(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        setCreateError('');
        setNotice('');

        if (selectedParticipants.length === 0) {
            setCreateError('Sélectionne au moins un interlocuteur.');

            return;
        }

        createRequest.setData(
            'participant_ids',
            selectedParticipants.map((participant) => participant.id),
        );
        void createRequest.post(createDiscussion.url(), {
            onSuccess: (response) => {
                const discussionId = response.data.id;
                createRequest.reset();
                setSelectedParticipants([]);
                setNotice(
                    'La discussion a été créée et le premier message envoyé.',
                );
                void loadDiscussions(1);
                void loadDiscussionDetails(discussionId);
            },
            onError: (errors) =>
                setCreateError(
                    errors.message ??
                        errors.participant_ids ??
                        errors.subject ??
                        'Vérifie les informations de la discussion.',
                ),
            onHttpException: () =>
                setCreateError(
                    'Tu ne disposes pas des droits nécessaires pour créer cette discussion.',
                ),
            onNetworkError: () =>
                setCreateError(
                    'Connexion impossible. Vérifie le serveur puis réessaie.',
                ),
        });
    }

    function submitMessage(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        if (selectedDiscussionId === null || !messageRequest.data.body.trim()) {
            return;
        }

        setMessageError('');
        void messageRequest.post(storeMessage.url(selectedDiscussionId), {
            onSuccess: () => {
                messageRequest.reset();
                void loadDiscussionDetails(selectedDiscussionId);
                void loadDiscussions(
                    discussionList.response?.current_page ?? 1,
                );
            },
            onError: (errors) =>
                setMessageError(
                    errors.body ?? 'Le message n’a pas pu être envoyé.',
                ),
            onHttpException: () =>
                setMessageError('Le message n’a pas pu être envoyé.'),
            onNetworkError: () =>
                setMessageError(
                    'Connexion impossible. Réessaie dans quelques instants.',
                ),
        });
    }

    const activeDiscussion =
        detailRequest.response?.data.discussion.id === selectedDiscussionId
            ? detailRequest.response.data
            : null;

    return (
        <section id="discussions" className="flex flex-col gap-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex items-start gap-3">
                    <MessageCircle className="mt-1 size-5 text-muted-foreground" />
                    <div>
                        <h2 className="text-xl font-semibold">Discussions</h2>
                        <p className="text-sm text-muted-foreground">
                            Échange des messages avec les administrateurs et les
                            agents.
                        </p>
                    </div>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => {
                        void loadDiscussions(
                            discussionList.response?.current_page ?? 1,
                        );
                        if (selectedDiscussionId !== null) {
                            void loadDiscussionDetails(selectedDiscussionId);
                        }
                    }}
                    disabled={
                        discussionList.processing || detailRequest.processing
                    }
                >
                    <RefreshCw /> Actualiser
                </Button>
            </div>

            {notice && (
                <p role="status" className="text-sm text-muted-foreground">
                    {notice}
                </p>
            )}

            <Card>
                <CardHeader>
                    <CardTitle>Nouvelle discussion</CardTitle>
                    <CardDescription>
                        Choisis un ou plusieurs interlocuteurs et envoie le
                        premier message.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form
                        className="grid gap-4 lg:grid-cols-2"
                        onSubmit={submitDiscussion}
                    >
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="discussion-subject">Sujet</Label>
                            <Input
                                id="discussion-subject"
                                value={createRequest.data.subject}
                                onChange={(event) =>
                                    createRequest.setData(
                                        'subject',
                                        event.target.value,
                                    )
                                }
                                maxLength={200}
                                required
                            />
                        </div>

                        <div className="flex flex-col gap-2 lg:row-span-3">
                            <Label htmlFor="discussion-participant-search">
                                Rechercher un interlocuteur
                            </Label>
                            <div className="flex gap-2">
                                <Input
                                    id="discussion-participant-search"
                                    value={participantSearch}
                                    onKeyDown={(event) => {
                                        if (event.key === 'Enter') {
                                            event.preventDefault();
                                            void loadParticipants(
                                                1,
                                                participantSearch,
                                            );
                                        }
                                    }}
                                    onChange={(event) =>
                                        setParticipantSearch(event.target.value)
                                    }
                                    placeholder="Nom de l’agent ou de l’administrateur"
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        void loadParticipants(
                                            1,
                                            participantSearch,
                                        )
                                    }
                                >
                                    Rechercher
                                </Button>
                            </div>
                            {directoryError && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {directoryError}
                                </p>
                            )}
                            {participantList.processing &&
                            !participantList.response ? (
                                <p className="text-sm text-muted-foreground">
                                    Chargement des interlocuteurs…
                                </p>
                            ) : (
                                <div className="max-h-52 overflow-y-auto rounded-md border p-2">
                                    {participantList.response?.data.length ? (
                                        <div className="flex flex-col gap-1">
                                            {participantList.response.data.map(
                                                (participant) => {
                                                    const checked =
                                                        selectedParticipants.some(
                                                            (item) =>
                                                                item.id ===
                                                                participant.id,
                                                        );

                                                    return (
                                                        <Label
                                                            key={participant.id}
                                                            className="flex cursor-pointer items-center gap-3 rounded-md p-2 hover:bg-muted"
                                                        >
                                                            <Checkbox
                                                                checked={
                                                                    checked
                                                                }
                                                                onCheckedChange={(
                                                                    value,
                                                                ) =>
                                                                    toggleParticipant(
                                                                        participant,
                                                                        value ===
                                                                            true,
                                                                    )
                                                                }
                                                            />
                                                            <span className="min-w-0 flex-1 truncate text-sm">
                                                                {
                                                                    participant.name
                                                                }
                                                            </span>
                                                            <Badge variant="outline">
                                                                {
                                                                    roleLabels[
                                                                        participant
                                                                            .role
                                                                    ]
                                                                }
                                                            </Badge>
                                                        </Label>
                                                    );
                                                },
                                            )}
                                        </div>
                                    ) : (
                                        <p className="p-2 text-sm text-muted-foreground">
                                            Aucun interlocuteur trouvé.
                                        </p>
                                    )}
                                </div>
                            )}
                            {participantList.response &&
                                participantList.response.last_page > 1 && (
                                    <div className="flex items-center justify-between text-xs text-muted-foreground">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            disabled={
                                                participantList.processing ||
                                                participantList.response
                                                    .current_page <= 1
                                            }
                                            onClick={() =>
                                                void loadParticipants(
                                                    participantList.response!
                                                        .current_page - 1,
                                                    participantSearch,
                                                )
                                            }
                                        >
                                            Précédent
                                        </Button>
                                        <span>
                                            Page{' '}
                                            {
                                                participantList.response
                                                    .current_page
                                            }{' '}
                                            sur{' '}
                                            {participantList.response.last_page}
                                        </span>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            disabled={
                                                participantList.processing ||
                                                participantList.response
                                                    .current_page >=
                                                    participantList.response
                                                        .last_page
                                            }
                                            onClick={() =>
                                                void loadParticipants(
                                                    participantList.response!
                                                        .current_page + 1,
                                                    participantSearch,
                                                )
                                            }
                                        >
                                            Suivant
                                        </Button>
                                    </div>
                                )}
                            {selectedParticipants.length > 0 && (
                                <p className="text-xs text-muted-foreground">
                                    {selectedParticipants.length}{' '}
                                    interlocuteur(s) sélectionné(s)
                                </p>
                            )}
                        </div>

                        <div className="flex flex-col gap-2 lg:col-start-1">
                            <Label htmlFor="discussion-first-message">
                                Premier message
                            </Label>
                            <textarea
                                id="discussion-first-message"
                                className="min-h-24 rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                value={createRequest.data.message}
                                onChange={(event) =>
                                    createRequest.setData(
                                        'message',
                                        event.target.value,
                                    )
                                }
                                maxLength={10000}
                                required
                            />
                        </div>

                        {createError && (
                            <p
                                role="alert"
                                className="text-sm text-destructive lg:col-span-2"
                            >
                                {createError}
                            </p>
                        )}

                        <div className="lg:col-span-2">
                            <Button
                                type="submit"
                                disabled={
                                    createRequest.processing ||
                                    selectedParticipants.length === 0
                                }
                            >
                                <UsersRound />
                                {createRequest.processing
                                    ? 'Création en cours…'
                                    : 'Créer la discussion'}
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>

            <div className="grid gap-4 lg:grid-cols-[minmax(16rem,0.8fr)_minmax(0,1.7fr)]">
                <Card>
                    <CardHeader>
                        <CardTitle>Mes discussions</CardTitle>
                        <CardDescription>
                            {discussionList.response?.total ?? 0}{' '}
                            conversation(s)
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-3">
                        {listError && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {listError}
                            </p>
                        )}
                        {discussionList.processing &&
                        !discussionList.response ? (
                            <p className="text-sm text-muted-foreground">
                                Chargement des discussions…
                            </p>
                        ) : discussionList.response?.data.length ? (
                            <div className="flex flex-col gap-2">
                                {discussionList.response.data.map(
                                    (discussion) => {
                                        const otherParticipants =
                                            discussion.participants.filter(
                                                (participant) =>
                                                    participant.id !==
                                                    auth.user.id,
                                            );

                                        return (
                                            <button
                                                key={discussion.id}
                                                type="button"
                                                className={`flex flex-col gap-1 rounded-md border p-3 text-left transition-colors hover:bg-muted ${
                                                    selectedDiscussionId ===
                                                    discussion.id
                                                        ? 'border-primary bg-muted'
                                                        : ''
                                                }`}
                                                onClick={() =>
                                                    void loadDiscussionDetails(
                                                        discussion.id,
                                                    )
                                                }
                                            >
                                                <span className="font-medium">
                                                    {discussion.subject}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {otherParticipants
                                                        .map(
                                                            (participant) =>
                                                                participant.name,
                                                        )
                                                        .join(', ')}
                                                </span>
                                                <span className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                                                    <span>
                                                        {displayDate(
                                                            discussion.updated_at,
                                                        )}
                                                    </span>
                                                    <span>
                                                        {
                                                            discussion.messages_count
                                                        }{' '}
                                                        message(s)
                                                    </span>
                                                </span>
                                            </button>
                                        );
                                    },
                                )}
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                Aucune discussion pour le moment.
                            </p>
                        )}

                        {discussionList.response &&
                            discussionList.response.last_page > 1 && (
                                <div className="flex items-center justify-between">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={
                                            discussionList.processing ||
                                            discussionList.response
                                                .current_page <= 1
                                        }
                                        onClick={() =>
                                            void loadDiscussions(
                                                discussionList.response!
                                                    .current_page - 1,
                                            )
                                        }
                                    >
                                        Précédent
                                    </Button>
                                    <span className="text-xs text-muted-foreground">
                                        {discussionList.response.current_page} /{' '}
                                        {discussionList.response.last_page}
                                    </span>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={
                                            discussionList.processing ||
                                            discussionList.response
                                                .current_page >=
                                                discussionList.response
                                                    .last_page
                                        }
                                        onClick={() =>
                                            void loadDiscussions(
                                                discussionList.response!
                                                    .current_page + 1,
                                            )
                                        }
                                    >
                                        Suivant
                                    </Button>
                                </div>
                            )}
                    </CardContent>
                </Card>

                <Card className="min-w-0">
                    <CardHeader>
                        <CardTitle>
                            {activeDiscussion?.discussion.subject ??
                                'Conversation'}
                        </CardTitle>
                        <CardDescription>
                            {activeDiscussion?.discussion.participants
                                .filter(
                                    (participant) =>
                                        participant.id !== auth.user.id,
                                )
                                .map(
                                    (participant) =>
                                        `${participant.name} (${roleLabels[participant.role]})`,
                                )
                                .join(' · ') ??
                                'Sélectionne une discussion pour lire et envoyer des messages.'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex min-h-80 flex-col gap-4">
                        {detailError && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {detailError}
                            </p>
                        )}
                        {detailRequest.processing && !activeDiscussion ? (
                            <p className="text-sm text-muted-foreground">
                                Chargement de la conversation…
                            </p>
                        ) : activeDiscussion ? (
                            <>
                                {activeDiscussion.messages.last_page > 1 && (
                                    <div className="flex items-center justify-between">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            disabled={
                                                detailRequest.processing ||
                                                activeDiscussion.messages
                                                    .current_page <= 1
                                            }
                                            onClick={() =>
                                                void loadDiscussionDetails(
                                                    selectedDiscussionId!,
                                                    activeDiscussion.messages
                                                        .current_page - 1,
                                                )
                                            }
                                        >
                                            Messages précédents
                                        </Button>
                                        <span className="text-xs text-muted-foreground">
                                            {
                                                activeDiscussion.messages
                                                    .current_page
                                            }{' '}
                                            /{' '}
                                            {
                                                activeDiscussion.messages
                                                    .last_page
                                            }
                                        </span>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            disabled={
                                                detailRequest.processing ||
                                                activeDiscussion.messages
                                                    .current_page >=
                                                    activeDiscussion.messages
                                                        .last_page
                                            }
                                            onClick={() =>
                                                void loadDiscussionDetails(
                                                    selectedDiscussionId!,
                                                    activeDiscussion.messages
                                                        .current_page + 1,
                                                )
                                            }
                                        >
                                            Messages suivants
                                        </Button>
                                    </div>
                                )}

                                <div className="flex max-h-[28rem] flex-col gap-3 overflow-y-auto rounded-md border bg-muted/20 p-3">
                                    {activeDiscussion.messages.data.length ? (
                                        activeDiscussion.messages.data.map(
                                            (message) => {
                                                const isOwnMessage =
                                                    message.sender.id ===
                                                    auth.user.id;

                                                return (
                                                    <article
                                                        key={message.id}
                                                        className={`max-w-[90%] rounded-lg border p-3 ${
                                                            isOwnMessage
                                                                ? 'self-end bg-primary/10'
                                                                : 'self-start bg-background'
                                                        }`}
                                                    >
                                                        <div className="mb-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                                                            <span className="font-medium text-foreground">
                                                                {
                                                                    message
                                                                        .sender
                                                                        .name
                                                                }
                                                            </span>
                                                            <span>
                                                                {
                                                                    roleLabels[
                                                                        message
                                                                            .sender
                                                                            .role
                                                                    ]
                                                                }
                                                            </span>
                                                            <time
                                                                dateTime={
                                                                    message.created_at
                                                                }
                                                            >
                                                                {displayDate(
                                                                    message.created_at,
                                                                )}
                                                            </time>
                                                        </div>
                                                        <p className="text-sm break-words whitespace-pre-wrap">
                                                            {message.body}
                                                        </p>
                                                    </article>
                                                );
                                            },
                                        )
                                    ) : (
                                        <p className="text-sm text-muted-foreground">
                                            Aucun message dans cette discussion.
                                        </p>
                                    )}
                                </div>

                                <form
                                    className="flex flex-col gap-3"
                                    onSubmit={submitMessage}
                                >
                                    <Label htmlFor="discussion-reply">
                                        Répondre
                                    </Label>
                                    <textarea
                                        id="discussion-reply"
                                        className="min-h-20 rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                        value={messageRequest.data.body}
                                        onChange={(event) =>
                                            messageRequest.setData(
                                                'body',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={10000}
                                        required
                                    />
                                    {messageError && (
                                        <p
                                            role="alert"
                                            className="text-sm text-destructive"
                                        >
                                            {messageError}
                                        </p>
                                    )}
                                    <div className="flex justify-end">
                                        <Button
                                            type="submit"
                                            disabled={
                                                messageRequest.processing ||
                                                !messageRequest.data.body.trim()
                                            }
                                        >
                                            <Send />
                                            {messageRequest.processing
                                                ? 'Envoi…'
                                                : 'Envoyer'}
                                        </Button>
                                    </div>
                                </form>
                            </>
                        ) : (
                            <div className="flex flex-1 flex-col items-center justify-center gap-3 text-center text-sm text-muted-foreground">
                                <MessageCircle className="size-8" />
                                <p>
                                    Choisis une discussion dans la liste pour
                                    afficher les messages.
                                </p>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </section>
    );
}
