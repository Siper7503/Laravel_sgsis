import {
    useCallback,
    useEffect,
    useState,
    type ChangeEvent,
    type FormEvent,
    type ReactNode,
} from 'react';
import { Head, Link, useHttp } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    Download,
    FileSpreadsheet,
    Plus,
    RefreshCw,
    Upload,
} from 'lucide-react';
import { index as establishmentsPage } from '@/routes/admin/etablissements';
import {
    index as establishmentsIndex,
    store as createEstablishment,
} from '@/actions/App/Http/Controllers/Api/EtablissementController';
import { store as importEstablishments } from '@/actions/App/Http/Controllers/Api/EtablissementImportController';
import { dashboard } from '@/routes';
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

type EtablissementType = 'primaire' | 'secondaire';
type EtablissementStatus = 'public' | 'prive';

type Etablissement = {
    id: number;
    code: string;
    nom: string;
    type: EtablissementType;
    statut: EtablissementStatus | null;
    arrondissement: string | null;
    actif: boolean;
};

type ApiEnvelope<T> = {
    message: string;
    data: T;
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
};

type ImportError = {
    row: number | null;
    message: string;
};

type ImportPreviewRow = {
    code: string;
    nom: string;
    type: EtablissementType;
    statut: EtablissementStatus;
};

type ImportResult = {
    valid: boolean;
    dry_run: boolean;
    total_rows: number;
    created_count: number;
    error_count: number;
    errors: ImportError[];
    preview: ImportPreviewRow[];
};

type EstablishmentForm = {
    code: string;
    nom: string;
    type: EtablissementType;
    statut: EtablissementStatus;
    arrondissement: string;
    adresse: string;
    latitude: string;
    longitude: string;
    telephone: string;
    email: string;
    actif: boolean;
};

type ImportForm = {
    file: File | null;
    dry_run: boolean;
};

const templateCsv = [
    'code;nom;type;statut;arrondissement;adresse;latitude;longitude;telephone;email;actif',
    'EXEMPLE-PRIM-001;École primaire de démonstration;primaire;public;Ouagadougou 1;;;;;;oui',
    'EXEMPLE-SEC-001;Établissement secondaire de démonstration;secondaire;public;Ouagadougou 2;;;;;;oui',
    'EXEMPLE-PRIV-001;École privée de démonstration;primaire;prive;Bobo-Dioulasso 1;;;;;;non',
].join('\r\n');

function isObject(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function parseImportResponse(value: unknown): ApiEnvelope<ImportResult> | null {
    let responseData = value;

    if (typeof responseData === 'string') {
        try {
            responseData = JSON.parse(responseData) as unknown;
        } catch {
            return null;
        }
    }

    if (!isObject(responseData) || !isObject(responseData.data)) {
        return null;
    }

    const result = responseData.data;
    if (
        typeof result.valid !== 'boolean' ||
        typeof result.error_count !== 'number'
    ) {
        return null;
    }

    return responseData as ApiEnvelope<ImportResult>;
}

export default function EstablishmentsIndex() {
    const [establishments, setEstablishments] = useState<Etablissement[]>([]);
    const [listError, setListError] = useState('');
    const [createMessage, setCreateMessage] = useState('');
    const [importMessage, setImportMessage] = useState('');
    const [importResult, setImportResult] = useState<ImportResult | null>(null);

    const listRequest = useHttp<
        Record<string, never>,
        Paginated<Etablissement>
    >({});
    const createRequest = useHttp<
        EstablishmentForm,
        ApiEnvelope<Etablissement>
    >({
        code: '',
        nom: '',
        type: 'primaire',
        statut: 'public',
        arrondissement: '',
        adresse: '',
        latitude: '',
        longitude: '',
        telephone: '',
        email: '',
        actif: true,
    });
    const previewRequest = useHttp<ImportForm, ApiEnvelope<ImportResult>>({
        file: null,
        dry_run: true,
    });
    const confirmRequest = useHttp<ImportForm, ApiEnvelope<ImportResult>>({
        file: null,
        dry_run: false,
    });
    const pagination = listRequest.response;

    const loadEstablishments = useCallback(async () => {
        setListError('');
        await listRequest.get(establishmentsIndex.url(), {
            onSuccess: (response) => setEstablishments(response.data),
            onError: () =>
                setListError(
                    'La liste des établissements n’a pas pu être chargée.',
                ),
            onHttpException: () =>
                setListError(
                    'La liste des établissements n’a pas pu être chargée.',
                ),
            onNetworkError: () =>
                setListError(
                    'Connexion impossible. Vérifie le serveur puis réessaie.',
                ),
        });
    }, [listRequest.get]);

    useEffect(() => {
        void loadEstablishments();
    }, [loadEstablishments]);

    function submitEstablishment(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setCreateMessage('');

        void createRequest.post(createEstablishment.url(), {
            onSuccess: (response) => {
                setCreateMessage(response.message);
                createRequest.reset();
                void loadEstablishments();
            },
            onHttpException: () =>
                setCreateMessage(
                    'La création a échoué. Vérifie les champs puis réessaie.',
                ),
            onNetworkError: () =>
                setCreateMessage(
                    'Connexion impossible. Vérifie le serveur puis réessaie.',
                ),
        });
    }

    function selectImportFile(event: ChangeEvent<HTMLInputElement>) {
        const file = event.target.files?.[0] ?? null;
        previewRequest.setData('file', file);
        confirmRequest.setData('file', file);
        setImportResult(null);
        setImportMessage('');
    }

    async function previewImport() {
        if (!previewRequest.data.file) {
            setImportMessage(
                'Choisis un fichier CSV ou Excel avant de lancer l’aperçu.',
            );
            return;
        }

        setImportMessage('');
        setImportResult(null);

        await previewRequest.post(importEstablishments.url(), {
            onSuccess: (response) => {
                setImportResult(response.data);
                setImportMessage(response.message);
            },
            onError: (errors) =>
                setImportMessage(
                    errors.file ?? 'Le fichier ne peut pas être analysé.',
                ),
            onHttpException: (response) => {
                const body = parseImportResponse(response.data);
                setImportResult(body?.data ?? null);
                setImportMessage(
                    body?.message ?? 'Le fichier ne peut pas être analysé.',
                );
            },
            onNetworkError: () =>
                setImportMessage(
                    'Connexion impossible. Vérifie le serveur puis réessaie.',
                ),
        });
    }

    async function confirmImport() {
        if (
            !confirmRequest.data.file ||
            !importResult?.valid ||
            importResult.error_count > 0
        ) {
            return;
        }

        setImportMessage('');
        await confirmRequest.post(importEstablishments.url(), {
            onSuccess: (response) => {
                setImportResult(response.data);
                setImportMessage(response.message);
                confirmRequest.reset();
                previewRequest.reset();
                void loadEstablishments();
            },
            onHttpException: (response) => {
                const body = parseImportResponse(response.data);
                setImportResult(body?.data ?? null);
                setImportMessage(
                    body?.message ??
                        'L’import a échoué. Relance l’aperçu du fichier avant de réessayer.',
                );
            },
            onNetworkError: () =>
                setImportMessage(
                    'Connexion impossible. Vérifie le serveur puis réessaie.',
                ),
        });
    }

    return (
        <>
            <Head title="Établissements" />
            <main className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="flex flex-col gap-2">
                        <Link
                            href={dashboard()}
                            className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                        >
                            <ArrowLeft className="size-4" /> Retour au tableau
                            de bord
                        </Link>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Gestion des établissements
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Ajoute une structure scolaire ou importe un fichier
                            complet après validation.
                        </p>
                    </div>
                </header>

                <div className="grid gap-6 xl:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Plus className="size-5" /> Ajouter un
                                établissement
                            </CardTitle>
                            <CardDescription>
                                Les quatre premiers champs sont obligatoires.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={submitEstablishment}
                                className="flex flex-col gap-4"
                            >
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Field
                                        label="Code administratif"
                                        error={createRequest.errors.code}
                                    >
                                        <Input
                                            value={createRequest.data.code}
                                            onChange={(event) =>
                                                createRequest.setData(
                                                    'code',
                                                    event.target.value,
                                                )
                                            }
                                            required
                                            maxLength={30}
                                        />
                                    </Field>
                                    <Field
                                        label="Nom de l’établissement"
                                        error={createRequest.errors.nom}
                                    >
                                        <Input
                                            value={createRequest.data.nom}
                                            onChange={(event) =>
                                                createRequest.setData(
                                                    'nom',
                                                    event.target.value,
                                                )
                                            }
                                            required
                                            maxLength={200}
                                        />
                                    </Field>
                                    <Field
                                        label="Niveau scolaire"
                                        error={createRequest.errors.type}
                                    >
                                        <select
                                            className={selectClassName}
                                            value={createRequest.data.type}
                                            onChange={(event) =>
                                                createRequest.setData(
                                                    'type',
                                                    event.target
                                                        .value as EtablissementType,
                                                )
                                            }
                                        >
                                            <option value="primaire">
                                                École primaire
                                            </option>
                                            <option value="secondaire">
                                                Établissement secondaire
                                            </option>
                                        </select>
                                    </Field>
                                    <Field
                                        label="Statut"
                                        error={createRequest.errors.statut}
                                    >
                                        <select
                                            className={selectClassName}
                                            value={createRequest.data.statut}
                                            onChange={(event) =>
                                                createRequest.setData(
                                                    'statut',
                                                    event.target
                                                        .value as EtablissementStatus,
                                                )
                                            }
                                        >
                                            <option value="public">
                                                Public
                                            </option>
                                            <option value="prive">Privé</option>
                                        </select>
                                    </Field>
                                    <Field
                                        label="Arrondissement"
                                        error={
                                            createRequest.errors.arrondissement
                                        }
                                    >
                                        <Input
                                            value={
                                                createRequest.data
                                                    .arrondissement
                                            }
                                            onChange={(event) =>
                                                createRequest.setData(
                                                    'arrondissement',
                                                    event.target.value,
                                                )
                                            }
                                            maxLength={100}
                                        />
                                    </Field>
                                    <Field
                                        label="Adresse"
                                        error={createRequest.errors.adresse}
                                    >
                                        <Input
                                            value={createRequest.data.adresse}
                                            onChange={(event) =>
                                                createRequest.setData(
                                                    'adresse',
                                                    event.target.value,
                                                )
                                            }
                                            maxLength={255}
                                        />
                                    </Field>
                                    <Field
                                        label="Latitude"
                                        error={createRequest.errors.latitude}
                                    >
                                        <Input
                                            type="number"
                                            step="any"
                                            min="-90"
                                            max="90"
                                            value={createRequest.data.latitude}
                                            onChange={(event) =>
                                                createRequest.setData(
                                                    'latitude',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Longitude"
                                        error={createRequest.errors.longitude}
                                    >
                                        <Input
                                            type="number"
                                            step="any"
                                            min="-180"
                                            max="180"
                                            value={createRequest.data.longitude}
                                            onChange={(event) =>
                                                createRequest.setData(
                                                    'longitude',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Téléphone"
                                        error={createRequest.errors.telephone}
                                    >
                                        <Input
                                            type="tel"
                                            value={createRequest.data.telephone}
                                            onChange={(event) =>
                                                createRequest.setData(
                                                    'telephone',
                                                    event.target.value,
                                                )
                                            }
                                            maxLength={30}
                                        />
                                    </Field>
                                    <Field
                                        label="E-mail (facultatif)"
                                        error={createRequest.errors.email}
                                    >
                                        <Input
                                            type="email"
                                            value={createRequest.data.email}
                                            onChange={(event) =>
                                                createRequest.setData(
                                                    'email',
                                                    event.target.value,
                                                )
                                            }
                                            maxLength={255}
                                        />
                                    </Field>
                                </div>
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={createRequest.data.actif}
                                        onChange={(event) =>
                                            createRequest.setData(
                                                'actif',
                                                event.target.checked,
                                            )
                                        }
                                        className="size-4 rounded border-input accent-primary"
                                    />
                                    Établissement actif
                                </label>
                                {createMessage && (
                                    <p
                                        role="status"
                                        className="text-sm text-muted-foreground"
                                    >
                                        {createMessage}
                                    </p>
                                )}
                                <div>
                                    <Button
                                        type="submit"
                                        disabled={createRequest.processing}
                                    >
                                        <Plus />
                                        {createRequest.processing
                                            ? 'Enregistrement…'
                                            : 'Créer l’établissement'}
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <FileSpreadsheet className="size-5" /> Importer
                                un fichier
                            </CardTitle>
                            <CardDescription>
                                Le premier envoi vérifie le fichier sans créer
                                de données. L’import n’est possible qu’après un
                                aperçu valide.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-4">
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-dashed p-4">
                                <div className="flex flex-col gap-1">
                                    <Label htmlFor="establishments-file">
                                        Fichier CSV ou Excel (.xlsx)
                                    </Label>
                                    <p className="text-xs text-muted-foreground">
                                        10 Mo maximum · 1 000 lignes maximum
                                    </p>
                                </div>
                                <Input
                                    id="establishments-file"
                                    type="file"
                                    accept=".csv,.xlsx"
                                    onChange={selectImportFile}
                                    className="max-w-sm"
                                />
                            </div>
                            {previewRequest.data.file && (
                                <p className="text-sm text-muted-foreground">
                                    Fichier choisi :{' '}
                                    {previewRequest.data.file.name}
                                </p>
                            )}
                            <p className="text-sm text-muted-foreground">
                                Colonnes requises : <code>code</code>,{' '}
                                <code>nom</code>, <code>type</code>,{' '}
                                <code>statut</code>. Les codes Excel doivent
                                être au format texte pour garder les zéros
                                initiaux.
                            </p>
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="button"
                                    onClick={() => void previewImport()}
                                    disabled={
                                        !previewRequest.data.file ||
                                        previewRequest.processing ||
                                        confirmRequest.processing
                                    }
                                >
                                    <Upload />
                                    {previewRequest.processing
                                        ? 'Analyse…'
                                        : 'Vérifier le fichier'}
                                </Button>
                                <a
                                    href={`data:text/csv;charset=utf-8,${encodeURIComponent(`\uFEFF${templateCsv}`)}`}
                                    download="etablissements-import-exemple.csv"
                                    className="inline-flex h-9 items-center gap-2 rounded-md border border-input px-4 text-sm font-medium hover:bg-accent"
                                >
                                    <Download className="size-4" /> Télécharger
                                    le modèle
                                </a>
                            </div>

                            {importMessage && (
                                <p
                                    role="status"
                                    className="text-sm text-muted-foreground"
                                >
                                    {importMessage}
                                </p>
                            )}

                            {importResult && (
                                <div className="flex flex-col gap-4 rounded-lg border p-4">
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <div>
                                            <p className="font-medium">
                                                {importResult.valid &&
                                                importResult.error_count === 0
                                                    ? 'Fichier valide'
                                                    : 'Corrections requises'}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {importResult.total_rows} lignes
                                                · {importResult.error_count}{' '}
                                                erreur(s)
                                            </p>
                                        </div>
                                        {importResult.valid &&
                                            importResult.error_count === 0 &&
                                            importResult.dry_run && (
                                                <Button
                                                    type="button"
                                                    variant="secondary"
                                                    onClick={() =>
                                                        void confirmImport()
                                                    }
                                                    disabled={
                                                        confirmRequest.processing ||
                                                        !confirmRequest.data
                                                            .file
                                                    }
                                                >
                                                    <CheckCircle2 />
                                                    {confirmRequest.processing
                                                        ? 'Import…'
                                                        : 'Confirmer l’import'}
                                                </Button>
                                            )}
                                        {importResult.created_count > 0 && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() =>
                                                    void loadEstablishments()
                                                }
                                            >
                                                <RefreshCw /> Actualiser la
                                                liste
                                            </Button>
                                        )}
                                    </div>

                                    {importResult.errors.length > 0 && (
                                        <ul className="flex max-h-48 flex-col gap-2 overflow-auto rounded-md bg-destructive/5 p-3 text-sm text-destructive">
                                            {importResult.errors.map(
                                                (error, index) => (
                                                    <li
                                                        key={`${error.row ?? 'file'}-${index}`}
                                                    >
                                                        {error.row
                                                            ? `Ligne ${error.row} : `
                                                            : ''}
                                                        {error.message}
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    )}

                                    {importResult.preview.length > 0 && (
                                        <div className="overflow-x-auto rounded-md border">
                                            <table className="w-full text-left text-sm">
                                                <thead className="bg-muted/60 text-muted-foreground">
                                                    <tr>
                                                        <th className="px-3 py-2">
                                                            Code
                                                        </th>
                                                        <th className="px-3 py-2">
                                                            Nom
                                                        </th>
                                                        <th className="px-3 py-2">
                                                            Type
                                                        </th>
                                                        <th className="px-3 py-2">
                                                            Statut
                                                        </th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {importResult.preview.map(
                                                        (row, index) => (
                                                            <tr
                                                                key={`${row.code}-${index}`}
                                                                className="border-t"
                                                            >
                                                                <td className="px-3 py-2">
                                                                    {row.code}
                                                                </td>
                                                                <td className="px-3 py-2">
                                                                    {row.nom}
                                                                </td>
                                                                <td className="px-3 py-2">
                                                                    {row.type ===
                                                                    'primaire'
                                                                        ? 'Primaire'
                                                                        : 'Secondaire'}
                                                                </td>
                                                                <td className="px-3 py-2">
                                                                    {row.statut ===
                                                                    'prive'
                                                                        ? 'Privé'
                                                                        : 'Public'}
                                                                </td>
                                                            </tr>
                                                        ),
                                                    )}
                                                </tbody>
                                            </table>
                                            {importResult.total_rows >
                                                importResult.preview.length && (
                                                <p className="border-t px-3 py-2 text-xs text-muted-foreground">
                                                    Aperçu des{' '}
                                                    {
                                                        importResult.preview
                                                            .length
                                                    }{' '}
                                                    premières lignes sur{' '}
                                                    {importResult.total_rows}.
                                                </p>
                                            )}
                                        </div>
                                    )}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3">
                        <div>
                            <CardTitle>Établissements enregistrés</CardTitle>
                            <CardDescription>
                                {listRequest.processing
                                    ? 'Chargement…'
                                    : `${establishments.length} affiché(s)`}
                            </CardDescription>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => void loadEstablishments()}
                            disabled={listRequest.processing}
                        >
                            <RefreshCw className="size-4" /> Actualiser
                        </Button>
                    </CardHeader>
                    <CardContent>
                        {listError && (
                            <p
                                role="alert"
                                className="mb-4 text-sm text-destructive"
                            >
                                {listError}
                            </p>
                        )}
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-muted/60 text-muted-foreground">
                                    <tr>
                                        <th className="px-4 py-3 font-medium">
                                            Code
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Nom
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Niveau
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Statut
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Arrondissement
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            État
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {establishments.map((establishment) => (
                                        <tr
                                            key={establishment.id}
                                            className="border-t"
                                        >
                                            <td className="px-4 py-3 font-mono text-xs">
                                                {establishment.code}
                                            </td>
                                            <td className="px-4 py-3 font-medium">
                                                {establishment.nom}
                                            </td>
                                            <td className="px-4 py-3">
                                                {establishment.type ===
                                                'primaire'
                                                    ? 'Primaire'
                                                    : 'Secondaire'}
                                            </td>
                                            <td className="px-4 py-3">
                                                {establishment.statut ===
                                                'prive'
                                                    ? 'Privé'
                                                    : 'Public'}
                                            </td>
                                            <td className="px-4 py-3">
                                                {establishment.arrondissement ??
                                                    '—'}
                                            </td>
                                            <td className="px-4 py-3">
                                                {establishment.actif
                                                    ? 'Actif'
                                                    : 'Inactif'}
                                            </td>
                                        </tr>
                                    ))}
                                    {establishments.length === 0 &&
                                        !listRequest.processing && (
                                            <tr>
                                                <td
                                                    colSpan={6}
                                                    className="px-4 py-10 text-center text-muted-foreground"
                                                >
                                                    Aucun établissement
                                                    enregistré.
                                                </td>
                                            </tr>
                                        )}
                                </tbody>
                            </table>
                        </div>
                        {pagination && pagination.last_page > 1 && (
                            <p className="mt-3 text-xs text-muted-foreground">
                                Page {pagination.current_page} sur{' '}
                                {pagination.last_page} · {pagination.total}{' '}
                                établissements. La liste présente la première
                                page.
                            </p>
                        )}
                    </CardContent>
                </Card>
            </main>
        </>
    );
}

const selectClassName =
    'border-input bg-background focus-visible:border-ring focus-visible:ring-ring/50 h-9 w-full rounded-md border px-3 text-sm shadow-xs outline-none focus-visible:ring-[3px]';

function Field({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <Label className="flex flex-col gap-2">
            <span>{label}</span>
            {children}
            {error && <p className="text-xs text-destructive">{error}</p>}
        </Label>
    );
}

EstablishmentsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Établissements',
            href: establishmentsPage(),
        },
    ],
};
