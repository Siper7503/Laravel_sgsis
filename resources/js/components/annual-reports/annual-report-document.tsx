import type { ReactNode } from 'react';
import { Download, FileText, Printer } from 'lucide-react';
import {
    pdf as exportPdf,
    word as exportWord,
} from '@/actions/App/Http/Controllers/Api/AnnualReportExportController';
import { Button } from '@/components/ui/button';

export type ReportDocument = {
    id: number;
    school_year: string;
    report_type: 'rentree' | 'sortie';
    status: string;
    form_version: number;
    data: Record<string, unknown>;
    etablissement: {
        id: number;
        nom: string;
        code: string;
        type: 'primaire' | 'secondaire';
        statut?: 'public' | 'prive' | null;
        arrondissement: string | null;
    };
};

const sectionOrder = [
    'identification',
    'localisation',
    'informations_generales',
    'partenariats',
    'organisation_etablissement',
    'effectifs_eleves',
    'affectations_etat',
    'effectifs_edi',
    'eleves_metiers',
    'personnel_enseignant',
    'personnel_direction',
    'personnel_administration',
    'personnels_specifiques',
    'personnels_appui_soutien',
    'preparation_rentree',
    'deroulement_rentree',
    'organes_gestion',
    'organisation_pedagogique',
    'fiches_professeurs',
    'professeurs_principaux',
    'matieres_specifiques',
    'cours_soir',
    'situation_financiere',
    'resultats_concours',
    'resultats_examens',
    'difficultes_solutions',
];

const sectionTitles: Record<string, string> = {
    identification: 'I. Identification',
    localisation: 'II. Localisation',
    informations_generales: 'III. Informations générales sur l’établissement',
    partenariats: 'III.2. Situation des relations de partenariat',
    organisation_etablissement:
        'III.3. Organisation spécifique de l’établissement',
    effectifs_eleves: 'III.4. Effectifs des élèves',
    affectations_etat: 'III.5. Effectifs des élèves affectés par l’État',
    effectifs_edi: 'III.6. Effectifs des élèves déplacés internes (EDI)',
    eleves_metiers: 'III.7. Élèves inscrits aux métiers',
    personnel_enseignant: 'IV. Personnel enseignant de l’établissement',
    personnel_direction: 'V. Personnel de direction de l’établissement',
    personnel_administration:
        'V. Personnel d’administration et de la vie scolaire',
    personnels_specifiques: 'VI. Personnels spécifiques',
    personnels_appui_soutien: 'VII. Personnels d’appui et de soutien',
    preparation_rentree: 'VIII. Préparation de la rentrée scolaire',
    deroulement_rentree: 'VIII. Déroulement de la rentrée scolaire',
    organes_gestion: 'IX. Organes de gestion et structures statutaires',
    organisation_pedagogique: 'XII. Organisation pédagogique',
    fiches_professeurs:
        'XIII. Fiches d’identification des professeurs et emplois du temps',
    professeurs_principaux: 'XIV. Liste des professeurs principaux',
    matieres_specifiques: 'XV. Liste des matières spécifiques enseignées',
    cours_soir: 'XVI. Situation des cours du soir',
    situation_financiere: 'XVII. Situation financière de l’établissement',
    resultats_concours: 'XVIII. Résultats aux concours',
    resultats_examens: 'Résultats des examens de fin d’année',
    difficultes_solutions:
        'XIX. Difficultés rencontrées et solutions envisagées',
};

const fieldTitles: Record<string, string> = {
    administrative_code: 'Code administratif',
    opening_act_reference: 'Références de l’acte d’ouverture',
    region: 'Région',
    province: 'Province',
    commune: 'Commune',
    arrondissement: 'Arrondissement',
    secteur: 'Secteur',
    village: 'Village',
    distance_to_authority_km: 'Distance par rapport à la direction (km)',
    postal_box: 'Boîte postale',
    street: 'Rue',
    telephone: 'Téléphone',
    email: 'E-mail',
    website: 'Site web',
    head_of_establishment: 'Chef d’établissement / Directeur des études',
    head_whatsapp: 'Contact WhatsApp',
    founder_name: 'Nom et prénom du fondateur',
    founder_whatsapp: 'Contact WhatsApp du fondateur',
    date_mise_en_oeuvre: 'Date de mise en œuvre',
    domaines_action: 'Domaines d’action',
    responsable: 'Responsable',
    denomination: 'Dénomination',
    classes_pedagogiques: 'Nombre de classes',
    nombre_classes: 'Nombre de classes',
    salles_abri_precaire: 'Salles sous abris précaires',
    salles_emprunt: 'Salles d’emprunt',
    salles_non_utilisees: 'Salles de classes non utilisées',
    filles: 'Filles',
    garcons: 'Garçons',
    total: 'Total',
    enseignants: 'Hommes',
    enseignantes: 'Femmes',
    sexe: 'Sexe',
    nom_complet: 'Nom et prénom(s)',
    fonction: 'Fonction',
    titre_capacite: 'Titre de capacité / diplôme',
    disciplines_enseignees: 'Discipline(s) enseignée(s)',
    observations: 'Observations',
    postes_a_pourvoir: 'Postes à pourvoir',
    date_periode: 'Date / période de réalisation',
    realisee: 'Réalisée',
    existe: 'Existe',
    motif_absence: 'Motif de non-existence',
    difficultes: 'Difficultés rencontrées',
    solutions_envisagees: 'Solutions envisagées',
    heures_dues: 'Nombre total d’heures dues',
    heures_assurees: 'Nombre total d’heures assurées',
    niveau: 'Niveau',
    serie: 'Série',
    classe: 'Classe',
    metier: 'Métier',
    examen: 'Examen',
    admis: 'Admis',
    presents: 'Présentés',
    inscrits: 'Inscrits',
    statut: 'Statut',
    categorie: 'Catégorie',
    membres: 'Membres',
    type: 'Type',
    charte: 'Charte',
    conventionne: 'Conventionné',
    polyvalent: 'Polyvalent',
    texte: 'Texte',
    devise: 'Devise',
    reglement_interieur_specifique: 'Règlement intérieur spécifique',
    projet_etablissement: 'Projet d’établissement',
    date_debut_effectif_cours: 'Date de début effectif des cours',
    exercice_precedent: 'Exercice antérieur',
    exercice_en_cours: 'Exercice en cours',
    recettes: 'Recettes',
    depenses: 'Dépenses',
    solde: 'Solde',
};

function labelFor(key: string): string {
    if (fieldTitles[key]) {
        return fieldTitles[key];
    }

    return key
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (letter) => letter.toLocaleUpperCase('fr-FR'));
}

function displayScalar(value: unknown): string {
    if (typeof value === 'boolean') {
        return value ? 'Oui' : 'Non';
    }

    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return typeof value === 'string' || typeof value === 'number'
        ? String(value)
        : '—';
}

function displayCell(value: unknown): ReactNode {
    if (Array.isArray(value)) {
        if (value.every((item) => typeof item !== 'object' || item === null)) {
            return value.length > 0 ? value.map(displayScalar).join(', ') : '—';
        }

        return (
            <div className="flex flex-col gap-1">
                {value.map((item, index) => (
                    <div key={index} className="rounded border p-2">
                        {displayCell(item)}
                    </div>
                ))}
            </div>
        );
    }

    if (value && typeof value === 'object') {
        return (
            <dl className="grid gap-x-4 gap-y-1 sm:grid-cols-2">
                {Object.entries(value as Record<string, unknown>).map(
                    ([key, nestedValue]) => (
                        <div key={key} className="flex flex-col">
                            <dt className="text-xs font-medium text-muted-foreground">
                                {labelFor(key)}
                            </dt>
                            <dd>{displayCell(nestedValue)}</dd>
                        </div>
                    ),
                )}
            </dl>
        );
    }

    return displayScalar(value);
}

function SectionContent({ value }: { value: unknown }): ReactNode {
    if (Array.isArray(value)) {
        const rows = value.filter(
            (item): item is Record<string, unknown> =>
                item !== null &&
                typeof item === 'object' &&
                !Array.isArray(item),
        );

        if (rows.length > 0) {
            const columns = Array.from(
                new Set(rows.flatMap((row) => Object.keys(row))),
            );

            return (
                <div className="overflow-x-auto">
                    <table className="w-full border-collapse text-left text-sm">
                        <thead>
                            <tr>
                                {columns.map((column) => (
                                    <th
                                        key={column}
                                        className="border bg-muted px-2 py-2 font-semibold"
                                    >
                                        {labelFor(column)}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((row, index) => (
                                <tr key={index}>
                                    {columns.map((column) => (
                                        <td
                                            key={column}
                                            className="border px-2 py-2 align-top"
                                        >
                                            {displayCell(row[column])}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            );
        }

        if (value.length === 0) {
            return (
                <p className="text-sm text-muted-foreground">Non renseigné.</p>
            );
        }

        return <p>{value.map(displayScalar).join(', ')}</p>;
    }

    if (value && typeof value === 'object') {
        const entries = Object.entries(value as Record<string, unknown>);

        if (entries.length === 0) {
            return (
                <p className="text-sm text-muted-foreground">Non renseigné.</p>
            );
        }

        return (
            <table className="w-full border-collapse text-left text-sm">
                <tbody>
                    {entries.map(([key, nestedValue]) => (
                        <tr key={key}>
                            <th className="w-1/3 border bg-muted/60 px-3 py-2 align-top font-medium">
                                {labelFor(key)}
                            </th>
                            <td className="border px-3 py-2 align-top">
                                {displayCell(nestedValue)}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        );
    }

    return <p>{displayScalar(value)}</p>;
}

export function AnnualReportDocument({ report }: { report: ReportDocument }) {
    const keys = Object.keys(report.data).sort((left, right) => {
        const leftIndex = sectionOrder.indexOf(left);
        const rightIndex = sectionOrder.indexOf(right);

        return (
            (leftIndex === -1 ? sectionOrder.length : leftIndex) -
            (rightIndex === -1 ? sectionOrder.length : rightIndex)
        );
    });

    function printDocument(): void {
        window.print();
    }

    return (
        <div id="annual-report-document" className="flex flex-col gap-5">
            <style>{`
                @media print {
                    @page { size: A4 landscape; margin: 12mm; }
                    body * { visibility: hidden !important; }
                    #annual-report-document, #annual-report-document * { visibility: visible !important; }
                    #annual-report-document { position: absolute; inset: 0; width: 100%; padding: 0; color: #111; background: white; }
                    #annual-report-document .no-print { display: none !important; }
                    #annual-report-document article { break-inside: avoid; border-color: #888; }
                    #annual-report-document table { break-inside: auto; }
                    #annual-report-document tr { break-inside: avoid; }
                }
            `}</style>

            <div className="no-print flex flex-wrap gap-2">
                <Button type="button" variant="outline" onClick={printDocument}>
                    <Printer /> Imprimer / enregistrer en PDF
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() =>
                        window.location.assign(exportPdf.url(report.id))
                    }
                >
                    <Download /> Télécharger le PDF officiel
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() =>
                        window.location.assign(exportWord.url(report.id))
                    }
                >
                    <FileText /> Télécharger le DOCX
                </Button>
            </div>

            <header className="border-b-2 pb-4 text-center">
                <div className="grid gap-3 text-xs font-semibold uppercase sm:grid-cols-2">
                    <p>
                        Ministère de l’Enseignement secondaire et de la
                        Formation professionnelle et technique
                    </p>
                    <p>
                        Burkina Faso
                        <br />
                        La Patrie ou la Mort, nous Vaincrons
                    </p>
                </div>
                <p className="mt-5 text-xs text-muted-foreground uppercase">
                    {displayScalar(
                        (
                            report.data.localisation as
                                | Record<string, unknown>
                                | undefined
                        )?.region,
                    )}
                </p>
                <h2 className="mt-3 text-xl font-bold uppercase">
                    Rapport de{' '}
                    {report.report_type === 'rentree' ? 'rentrée' : 'sortie'}
                </h2>
                <p className="mt-1 font-medium">
                    {report.etablissement.nom} · Code{' '}
                    {report.etablissement.code}
                </p>
                <p className="text-sm">Année scolaire : {report.school_year}</p>
            </header>

            {keys.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Aucune rubrique n’est encore renseignée.
                </p>
            ) : (
                keys.map((key) => (
                    <article key={key} className="rounded-md border p-4">
                        <h3 className="mb-3 border-b pb-2 text-base font-bold uppercase">
                            {sectionTitles[key] ?? labelFor(key)}
                        </h3>
                        <SectionContent value={report.data[key]} />
                    </article>
                ))
            )}

            <footer className="border-t pt-4 text-right text-sm">
                Fait à ______________________, le ____ / ____ / ______
                <br />
                <strong>Le Proviseur / Directeur / Directeur des études</strong>
            </footer>
        </div>
    );
}
