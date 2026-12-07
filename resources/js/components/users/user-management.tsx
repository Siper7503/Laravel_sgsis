import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { useHttp } from '@inertiajs/react';
import { RefreshCw, UserPlus, Users } from 'lucide-react';
import { index as establishmentsIndex } from '@/actions/App/Http/Controllers/Api/EtablissementController';
import { store as assignAgent } from '@/actions/App/Http/Controllers/Api/EtablissementAgentController';
import {
    index as usersIndex,
    store as createUser,
    updateAccess as updateUserAccess,
} from '@/actions/App/Http/Controllers/Api/UserController';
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
import type { UserRole } from '@/types/auth';

type AssignableRole = 'admin' | 'agent' | 'usager';
type OrganizationalFunction =
    | 'directeur_dse'
    | 'directeur_dgss'
    | 'proviseur'
    | 'directeur_ecole';

type ManagedUser = {
    id: number;
    name: string;
    email: string;
    role: AssignableRole;
    organizational_function: OrganizationalFunction | null;
    is_active: boolean;
    created_at: string;
};

type Establishment = {
    id: number;
    code: string;
    nom: string;
    type: 'primaire' | 'secondaire';
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
};

type NewUserForm = {
    name: string;
    email: string;
    role: AssignableRole;
    organizational_function: OrganizationalFunction | '';
};

type UserFilters = {
    role: string;
    is_active: string;
};

type ApiResponse<T> = {
    message: string;
    data: T;
};

const roleLabels: Record<AssignableRole, string> = {
    admin: 'Administrateur',
    agent: 'Agent',
    usager: 'Usager',
};

const functionLabels: Record<OrganizationalFunction, string> = {
    directeur_dse: 'Directeur de la DSE',
    directeur_dgss: 'Directeur de la DGSS',
    proviseur: 'Proviseur',
    directeur_ecole: 'Directeur d’école',
};

function rolesFor(role: UserRole): AssignableRole[] {
    return role === 'superadmin'
        ? ['admin', 'agent', 'usager']
        : ['agent', 'usager'];
}

function functionsFor(role: AssignableRole): OrganizationalFunction[] {
    if (role === 'admin') {
        return ['directeur_dse', 'directeur_dgss'];
    }

    if (role === 'agent') {
        return ['proviseur', 'directeur_ecole'];
    }

    return [];
}

function defaultFunction(role: AssignableRole): OrganizationalFunction | '' {
    return functionsFor(role)[0] ?? '';
}

function establishmentTypeFor(
    organizationalFunction: OrganizationalFunction | '',
): Establishment['type'] | null {
    if (organizationalFunction === 'directeur_ecole') {
        return 'primaire';
    }

    if (organizationalFunction === 'proviseur') {
        return 'secondaire';
    }

    return null;
}

function fieldError(
    errors: Record<string, string>,
    field: string,
): string | null {
    return errors[field] ?? null;
}

export function UserManagement({ role }: { role: UserRole }) {
    const initialRole: AssignableRole =
        role === 'superadmin' ? 'admin' : 'agent';
    const [formErrors, setFormErrors] = useState<Record<string, string>>({});
    const [formMessage, setFormMessage] = useState('');
    const [actionMessage, setActionMessage] = useState('');
    const [filters, setFilters] = useState<UserFilters>({
        role: '',
        is_active: '',
    });
    const [establishmentPage, setEstablishmentPage] = useState(1);
    const [lastEstablishmentPage, setLastEstablishmentPage] = useState(1);
    const [selectedEstablishmentId, setSelectedEstablishmentId] = useState('');
    const [accessReasons, setAccessReasons] = useState<Record<number, string>>(
        {},
    );

    const userList = useHttp<Record<string, never>, Paginated<ManagedUser>>({});
    const establishmentList = useHttp<
        Record<string, never>,
        Paginated<Establishment>
    >({});
    const createRequest = useHttp<NewUserForm, ApiResponse<ManagedUser>>({
        name: '',
        email: '',
        role: initialRole,
        organizational_function: defaultFunction(initialRole),
    });
    const assignmentRequest = useHttp<
        Record<string, never>,
        { message: string }
    >({});
    const accessRequest = useHttp<
        { is_active: boolean; reason: string },
        ApiResponse<ManagedUser>
    >({ is_active: false, reason: '' });

    const loadUsers = useCallback(
        async (page = 1, appliedFilters = filters) => {
            const query: Record<string, string | number> = {
                page,
                per_page: 20,
            };

            if (appliedFilters.role) {
                query.role = appliedFilters.role;
            }
            if (appliedFilters.is_active) {
                query.is_active = appliedFilters.is_active;
            }

            await userList.get(usersIndex.url({ query }), {
                onHttpException: () =>
                    setActionMessage(
                        'La liste des comptes ne peut pas être chargée.',
                    ),
                onNetworkError: () =>
                    setActionMessage(
                        'Connexion impossible. Réessaie dans quelques instants.',
                    ),
            });
        },
        [filters, userList.get],
    );

    const loadEstablishments = useCallback(
        async (page: number) => {
            await establishmentList.get(
                establishmentsIndex.url({ query: { page } }),
                {
                    onSuccess: (response) => {
                        setEstablishmentPage(response.current_page);
                        setLastEstablishmentPage(response.last_page);
                    },
                    onHttpException: () =>
                        setFormMessage(
                            'La liste des établissements ne peut pas être chargée.',
                        ),
                    onNetworkError: () =>
                        setFormMessage(
                            'Connexion impossible. Réessaie dans quelques instants.',
                        ),
                },
            );
        },
        [establishmentList.get],
    );

    useEffect(() => {
        void loadUsers(1);
        void loadEstablishments(1);
    }, [loadEstablishments, loadUsers]);

    function changeRole(nextRole: AssignableRole): void {
        createRequest.setData({
            ...createRequest.data,
            role: nextRole,
            organizational_function: defaultFunction(nextRole),
        });
        setSelectedEstablishmentId('');
    }

    function submitUser(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        setFormErrors({});
        setFormMessage('');

        const form = createRequest.data;
        const establishmentId = selectedEstablishmentId;

        if (form.role === 'agent' && !establishmentId) {
            setFormMessage(
                'Sélectionne un établissement pour affecter cet agent.',
            );

            return;
        }

        void createRequest.post(createUser.url(), {
            onSuccess: (response) => {
                if (form.role === 'agent' && establishmentId) {
                    void assignmentRequest.post(
                        assignAgent.url({
                            etablissement: Number(establishmentId),
                            agent: response.data.id,
                        }),
                        {
                            onSuccess: () => {
                                setFormMessage(
                                    'Compte agent créé, affecté à l’établissement et lien de définition du mot de passe envoyé.',
                                );
                                createRequest.reset();
                                setSelectedEstablishmentId('');
                                void loadUsers(1);
                            },
                            onError: () => {
                                setFormMessage(
                                    'Le compte a été créé et le lien envoyé, mais son affectation a échoué. Réessaie depuis cette page.',
                                );
                                void loadUsers(1);
                            },
                            onHttpException: () =>
                                setFormMessage(
                                    'Le compte a été créé, mais l’établissement n’a pas pu lui être affecté.',
                                ),
                            onNetworkError: () =>
                                setFormMessage(
                                    'Le compte a été créé, mais la connexion a échoué pendant son affectation.',
                                ),
                        },
                    );

                    return;
                }

                setFormMessage(
                    `${roleLabels[response.data.role]} créé. Le lien de définition du mot de passe a été envoyé.`,
                );
                createRequest.reset();
                void loadUsers(1);
            },
            onError: (errors) => {
                setFormErrors(errors as Record<string, string>);
                setFormMessage(
                    errors.email ??
                        errors.role ??
                        errors.organizational_function ??
                        'Vérifie les champs signalés.',
                );
            },
            onHttpException: () =>
                setFormMessage(
                    'Tu ne disposes pas des droits nécessaires pour créer ce compte.',
                ),
            onNetworkError: () =>
                setFormMessage(
                    'Connexion impossible. Vérifie le serveur puis réessaie.',
                ),
        });
    }

    function updateAccess(user: ManagedUser): void {
        const reason = (accessReasons[user.id] ?? '').trim();
        if (reason.length < 5) {
            setActionMessage(
                'Indique un motif d’au moins cinq caractères avant de modifier l’accès.',
            );

            return;
        }

        accessRequest.setData({ is_active: !user.is_active, reason });
        void accessRequest.patch(updateUserAccess.url(user.id), {
            onSuccess: (response) => {
                setActionMessage(response.message);
                setAccessReasons((previous) => ({
                    ...previous,
                    [user.id]: '',
                }));
                void loadUsers(userList.response?.current_page ?? 1);
            },
            onError: (errors) =>
                setActionMessage(
                    errors.reason ??
                        'Le changement d’accès n’a pas pu être enregistré.',
                ),
            onHttpException: () =>
                setActionMessage(
                    'Le changement d’accès n’a pas pu être enregistré.',
                ),
            onNetworkError: () =>
                setActionMessage(
                    'Connexion impossible. Réessaie dans quelques instants.',
                ),
        });
    }

    function applyFilters(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        void loadUsers(1, filters);
    }

    const availableRoles = rolesFor(role);
    const expectedEstablishmentType = establishmentTypeFor(
        createRequest.data.organizational_function,
    );
    const visibleEstablishments = (
        establishmentList.response?.data ?? []
    ).filter(
        (establishment) => establishment.type === expectedEstablishmentType,
    );
    const users = userList.response?.data ?? [];

    return (
        <section id="user-management" className="flex flex-col gap-5">
            <div className="flex items-start gap-3">
                <Users className="mt-1 size-5 text-muted-foreground" />
                <div>
                    <h2 className="text-xl font-semibold">
                        Gestion des comptes
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Crée les comptes autorisés pour ton profil et gère leur
                        accès.
                    </p>
                </div>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle>Créer un compte</CardTitle>
                    <CardDescription>
                        Le compte est activé et un lien de définition du mot de
                        passe est envoyé par e-mail.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form
                        className="grid gap-4 md:grid-cols-2"
                        onSubmit={submitUser}
                    >
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="managed-user-name">
                                Nom complet
                            </Label>
                            <Input
                                id="managed-user-name"
                                autoComplete="name"
                                value={createRequest.data.name}
                                onChange={(event) =>
                                    createRequest.setData(
                                        'name',
                                        event.target.value,
                                    )
                                }
                                required
                                maxLength={255}
                            />
                            {fieldError(formErrors, 'name') && (
                                <p className="text-sm text-destructive">
                                    {fieldError(formErrors, 'name')}
                                </p>
                            )}
                        </div>

                        <div className="flex flex-col gap-2">
                            <Label htmlFor="managed-user-email">
                                Adresse e-mail
                            </Label>
                            <Input
                                id="managed-user-email"
                                type="email"
                                autoComplete="email"
                                value={createRequest.data.email}
                                onChange={(event) =>
                                    createRequest.setData(
                                        'email',
                                        event.target.value,
                                    )
                                }
                                required
                                maxLength={255}
                            />
                            {fieldError(formErrors, 'email') && (
                                <p className="text-sm text-destructive">
                                    {fieldError(formErrors, 'email')}
                                </p>
                            )}
                        </div>

                        <div className="flex flex-col gap-2">
                            <Label htmlFor="managed-user-role">
                                Type de compte
                            </Label>
                            <select
                                id="managed-user-role"
                                className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                                value={createRequest.data.role}
                                onChange={(event) =>
                                    changeRole(
                                        event.target.value as AssignableRole,
                                    )
                                }
                            >
                                {availableRoles.map((availableRole) => (
                                    <option
                                        key={availableRole}
                                        value={availableRole}
                                    >
                                        {roleLabels[availableRole]}
                                    </option>
                                ))}
                            </select>
                            {fieldError(formErrors, 'role') && (
                                <p className="text-sm text-destructive">
                                    {fieldError(formErrors, 'role')}
                                </p>
                            )}
                        </div>

                        {functionsFor(createRequest.data.role).length > 0 && (
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="managed-user-function">
                                    Fonction
                                </Label>
                                <select
                                    id="managed-user-function"
                                    className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                                    value={
                                        createRequest.data
                                            .organizational_function
                                    }
                                    onChange={(event) => {
                                        createRequest.setData(
                                            'organizational_function',
                                            event.target
                                                .value as OrganizationalFunction,
                                        );
                                        setSelectedEstablishmentId('');
                                    }}
                                    required
                                >
                                    {functionsFor(createRequest.data.role).map(
                                        (organizationalFunction) => (
                                            <option
                                                key={organizationalFunction}
                                                value={organizationalFunction}
                                            >
                                                {
                                                    functionLabels[
                                                        organizationalFunction
                                                    ]
                                                }
                                            </option>
                                        ),
                                    )}
                                </select>
                                {fieldError(
                                    formErrors,
                                    'organizational_function',
                                ) && (
                                    <p className="text-sm text-destructive">
                                        {fieldError(
                                            formErrors,
                                            'organizational_function',
                                        )}
                                    </p>
                                )}
                            </div>
                        )}

                        {createRequest.data.role === 'agent' && (
                            <div className="flex flex-col gap-2 md:col-span-2">
                                <Label htmlFor="managed-user-establishment">
                                    Établissement d’affectation
                                </Label>
                                <div className="flex flex-col gap-2 sm:flex-row">
                                    <select
                                        id="managed-user-establishment"
                                        className="h-9 min-w-0 flex-1 rounded-md border border-input bg-background px-3 text-sm"
                                        value={selectedEstablishmentId}
                                        onChange={(event) =>
                                            setSelectedEstablishmentId(
                                                event.target.value,
                                            )
                                        }
                                        required
                                    >
                                        <option value="">
                                            Choisir un établissement
                                        </option>
                                        {visibleEstablishments.map(
                                            (establishment) => (
                                                <option
                                                    key={establishment.id}
                                                    value={establishment.id}
                                                >
                                                    {establishment.nom} ·{' '}
                                                    {establishment.code}
                                                </option>
                                            ),
                                        )}
                                    </select>
                                    <div className="flex items-center justify-between gap-2">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            disabled={
                                                establishmentList.processing ||
                                                establishmentPage <= 1
                                            }
                                            onClick={() =>
                                                void loadEstablishments(
                                                    establishmentPage - 1,
                                                )
                                            }
                                        >
                                            Précédent
                                        </Button>
                                        <span className="text-xs text-muted-foreground">
                                            {establishmentPage} /{' '}
                                            {lastEstablishmentPage}
                                        </span>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            disabled={
                                                establishmentList.processing ||
                                                establishmentPage >=
                                                    lastEstablishmentPage
                                            }
                                            onClick={() =>
                                                void loadEstablishments(
                                                    establishmentPage + 1,
                                                )
                                            }
                                        >
                                            Suivant
                                        </Button>
                                    </div>
                                </div>
                                {visibleEstablishments.length === 0 && (
                                    <p className="text-sm text-muted-foreground">
                                        Aucun établissement correspondant sur
                                        cette page. Parcours les pages pour
                                        trouver le bon type.
                                    </p>
                                )}
                                {formErrors.agent && (
                                    <p className="text-sm text-destructive">
                                        {formErrors.agent}
                                    </p>
                                )}
                            </div>
                        )}

                        {formMessage && (
                            <p role="status" className="text-sm md:col-span-2">
                                {formMessage}
                            </p>
                        )}

                        <div className="md:col-span-2">
                            <Button
                                type="submit"
                                disabled={
                                    createRequest.processing ||
                                    assignmentRequest.processing
                                }
                            >
                                <UserPlus />
                                {createRequest.processing ||
                                assignmentRequest.processing
                                    ? 'Création en cours…'
                                    : 'Créer le compte'}
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <CardTitle>Comptes gérés</CardTitle>
                            <CardDescription>
                                {userList.response?.total ?? 0} compte(s) dans
                                cette sélection.
                            </CardDescription>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                void loadUsers(
                                    userList.response?.current_page ?? 1,
                                )
                            }
                            disabled={userList.processing}
                        >
                            <RefreshCw /> Actualiser
                        </Button>
                    </div>
                </CardHeader>
                <CardContent className="flex flex-col gap-4">
                    <form
                        className="grid gap-3 sm:grid-cols-3"
                        onSubmit={applyFilters}
                    >
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="managed-user-filter-role">
                                Type de compte
                            </Label>
                            <select
                                id="managed-user-filter-role"
                                className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                                value={filters.role}
                                onChange={(event) =>
                                    setFilters((previous) => ({
                                        ...previous,
                                        role: event.target.value,
                                    }))
                                }
                            >
                                <option value="">Tous</option>
                                {availableRoles.map((availableRole) => (
                                    <option
                                        key={availableRole}
                                        value={availableRole}
                                    >
                                        {roleLabels[availableRole]}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="managed-user-filter-status">
                                État du compte
                            </Label>
                            <select
                                id="managed-user-filter-status"
                                className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                                value={filters.is_active}
                                onChange={(event) =>
                                    setFilters((previous) => ({
                                        ...previous,
                                        is_active: event.target.value,
                                    }))
                                }
                            >
                                <option value="">Tous</option>
                                <option value="true">Actifs</option>
                                <option value="false">Suspendus</option>
                            </select>
                        </div>
                        <div className="flex items-end">
                            <Button type="submit" variant="outline">
                                Filtrer
                            </Button>
                        </div>
                    </form>

                    {actionMessage && (
                        <p
                            role="status"
                            className="text-sm text-muted-foreground"
                        >
                            {actionMessage}
                        </p>
                    )}

                    {userList.processing && !userList.response ? (
                        <p className="text-sm text-muted-foreground">
                            Chargement des comptes…
                        </p>
                    ) : users.length > 0 ? (
                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-muted/60 text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2">Compte</th>
                                        <th className="px-3 py-2">
                                            Rôle / fonction
                                        </th>
                                        <th className="px-3 py-2">État</th>
                                        <th className="px-3 py-2">
                                            Modifier l’accès
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {users.map((user) => (
                                        <tr
                                            key={user.id}
                                            className="border-t align-top"
                                        >
                                            <td className="px-3 py-3">
                                                <p className="font-medium">
                                                    {user.name}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {user.email}
                                                </p>
                                            </td>
                                            <td className="px-3 py-3">
                                                <p>{roleLabels[user.role]}</p>
                                                {user.organizational_function && (
                                                    <p className="text-xs text-muted-foreground">
                                                        {
                                                            functionLabels[
                                                                user
                                                                    .organizational_function
                                                            ]
                                                        }
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-3 py-3">
                                                <Badge
                                                    variant={
                                                        user.is_active
                                                            ? 'default'
                                                            : 'destructive'
                                                    }
                                                >
                                                    {user.is_active
                                                        ? 'Actif'
                                                        : 'Suspendu'}
                                                </Badge>
                                            </td>
                                            <td className="min-w-64 px-3 py-3">
                                                <div className="flex flex-col gap-2">
                                                    <Input
                                                        aria-label={`Motif pour ${user.name}`}
                                                        placeholder="Motif obligatoire (5 caractères min.)"
                                                        value={
                                                            accessReasons[
                                                                user.id
                                                            ] ?? ''
                                                        }
                                                        onChange={(event) =>
                                                            setAccessReasons(
                                                                (previous) => ({
                                                                    ...previous,
                                                                    [user.id]:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                        maxLength={1000}
                                                    />
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant={
                                                            user.is_active
                                                                ? 'destructive'
                                                                : 'outline'
                                                        }
                                                        disabled={
                                                            accessRequest.processing ||
                                                            (
                                                                accessReasons[
                                                                    user.id
                                                                ] ?? ''
                                                            ).trim().length < 5
                                                        }
                                                        onClick={() =>
                                                            updateAccess(user)
                                                        }
                                                    >
                                                        {user.is_active
                                                            ? 'Suspendre le compte'
                                                            : 'Réactiver le compte'}
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            Aucun compte ne correspond à ces filtres.
                        </p>
                    )}

                    {userList.response && userList.response.last_page > 1 && (
                        <div className="flex items-center justify-between gap-3">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={
                                    userList.processing ||
                                    userList.response.current_page <= 1
                                }
                                onClick={() =>
                                    void loadUsers(
                                        userList.response!.current_page - 1,
                                    )
                                }
                            >
                                Précédent
                            </Button>
                            <span className="text-sm text-muted-foreground">
                                Page {userList.response.current_page} sur{' '}
                                {userList.response.last_page}
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={
                                    userList.processing ||
                                    userList.response.current_page >=
                                        userList.response.last_page
                                }
                                onClick={() =>
                                    void loadUsers(
                                        userList.response!.current_page + 1,
                                    )
                                }
                            >
                                Suivant
                            </Button>
                        </div>
                    )}
                </CardContent>
            </Card>
        </section>
    );
}
