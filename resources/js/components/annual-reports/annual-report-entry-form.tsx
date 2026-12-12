import { useCallback, useEffect, useMemo, useState } from 'react';
import { useHttp } from '@inertiajs/react';
import { Plus, Save, Trash2, X } from 'lucide-react';
import {
    store as createAnnualReport,
    update as updateAnnualReport,
} from '@/actions/App/Http/Controllers/Api/AnnualReportController';
import { current as getCurrentDeadline } from '@/actions/App/Http/Controllers/Api/AnnualReportDeadlineController';
import { index as establishmentsIndex } from '@/actions/App/Http/Controllers/Api/EtablissementController';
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
import type { ReportDocument } from '@/components/annual-reports/annual-report-document';

type Establishment = {
    id: number;
    code: string;
    nom: string;
    type: 'primaire' | 'secondaire';
    statut: 'public' | 'prive' | null;
    arrondissement: string | null;
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
};

type AnnualReportType = 'rentree' | 'sortie';
type JsonObject = Record<string, unknown>;

type ApiEnvelope<T> = { data: T };

type CurrentDeadline = {
    due_at: string;
    is_submission_reopened: boolean;
};

type CurrentDeadlineResponse = {
    data: CurrentDeadline | null;
    is_overdue: boolean;
    is_submission_open: boolean;
};

const primarySections = [
    'identification',
    'localisation',
    'informations_generales',
    'partenariats',
    'organisation_etablissement',
    'effectifs_eleves',
    'personnel_enseignant',
    'effectifs_edi',
    'personnel_direction',
    'personnel_administration',
    'personnels_appui_soutien',
    'preparation_rentree',
    'deroulement_rentree',
    'organes_gestion',
    'organisation_pedagogique',
    'difficultes_solutions',
];

const secondarySections = [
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
    'resultats_concours',
    'difficultes_solutions',
];

const reportSectionTitles: Record<string, string> = {
    identification: 'I. Identification',
    localisation: 'II. Localisation',
    informations_generales: 'III. Informations générales sur l’établissement',
    partenariats: 'Partenariats',
    organisation_etablissement: 'Organisation spécifique de l’établissement',
    effectifs_eleves: 'Effectifs des élèves et infrastructures',
    affectations_etat: 'Élèves affectés par l’État',
    effectifs_edi: 'Élèves déplacés internes (EDI)',
    eleves_metiers: 'Élèves inscrits aux métiers',
    personnel_enseignant: 'IV. Personnel enseignant',
    personnel_direction: 'V. Personnel de direction',
    personnel_administration:
        'Personnel d’administration et de la vie scolaire',
    personnels_specifiques: 'VI. Personnels spécifiques',
    personnels_appui_soutien: 'VII. Personnels d’appui et de soutien',
    preparation_rentree: 'VIII. Préparation de la rentrée scolaire',
    deroulement_rentree: 'Déroulement de la rentrée scolaire',
    organes_gestion: 'IX. Organes de gestion et structures statutaires',
    organisation_pedagogique: 'XII. Organisation pédagogique',
    fiches_professeurs: 'XIII. Fiches d’identification des professeurs',
    professeurs_principaux: 'XIV. Professeurs principaux',
    matieres_specifiques: 'XV. Matières spécifiques enseignées',
    cours_soir: 'XVI. Situation des cours du soir',
    situation_financiere: 'XVII. Situation financière',
    resultats_concours: 'XVIII. Résultats des concours',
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
    niveau: 'Niveau',
    serie: 'Série',
    nombre_classes: 'Nombre de classes',
    classes_pedagogiques: 'Nombre de classes pédagogiques',
    filles: 'Filles',
    garcons: 'Garçons',
    salles_classe: 'Salles de classe',
    salles_abri_precaire: 'Salles sous abris précaires',
    salles_emprunt: 'Salles d’emprunt',
    salles_non_utilisees: 'Salles de classes non utilisées',
    salles_classe_non_utilisees: 'Salles de classes non utilisées',
    affectes_commission: 'Affectés par la commission',
    recus_transfert: 'Reçus sur transfert',
    presents_15_novembre: 'Présents au 15 novembre',
    date_debut_effectif_cours: 'Date de début effectif des cours',
    date_periode: 'Date / période de réalisation',
    realisee: 'Activité réalisée',
    existe: 'Existe',
    motif_absence: 'Motif de non-existence',
    date_mise_en_oeuvre: 'Date de mise en œuvre',
    domaines_action: 'Domaines d’action',
    responsable: 'Nom et prénom du responsable',
    denomination: 'Dénomination',
    type: 'Type',
    texte: 'Texte',
    polyvalent: 'Polyvalent',
    conventionne: 'Conventionné',
    nom_complet: 'Nom et prénom(s)',
    fonction: 'Fonction',
    sexe: 'Sexe',
    titre_capacite: 'Titre de capacité / diplôme',
    disciplines_enseignees: 'Discipline(s) enseignée(s)',
    observations: 'Observations',
    postes_a_pourvoir: 'Postes à pourvoir',
    heures_dues: 'Nombre total d’heures dues',
    heures_assurees: 'Nombre total d’heures assurées',
    matiere: 'Matière',
    enseignant: 'Enseignant',
    examen: 'Concours / examen',
    inscrits: 'Inscrits',
    presentes: 'Présentés',
    admis: 'Admis',
    difficultes: 'Difficultés rencontrées',
    solutions_envisagees: 'Solutions envisagées',
    statut: 'Statut',
    categorie: 'Catégorie',
    membres: 'Membres',
    exercice_precedent: 'Exercice antérieur',
    exercice_en_cours: 'Exercice en cours',
    recettes: 'Recettes',
    depenses: 'Dépenses',
    frais_participation_scolarite: 'Frais de participation / scolarité',
    autres_contributions_ce: 'Autre contribution du conseil d’établissement',
    subvention_vacation: 'Subvention pour la vacation',
    subventions_collectivites_territoriales:
        'Subvention des collectivités territoriales',
    autres_recettes: 'Autres recettes',
    reversement_10_pourcent_dr_dp: 'Reversement 10 % (DR et DP)',
    salaires_personnel: 'Salaire du personnel',
    frais_vacation: 'Frais de vacation',
    investissements_equipements: 'Investissements et équipements',
    autres_charges: 'Autres charges',
};

const schoolDays = [
    'lundi',
    'mardi',
    'mercredi',
    'jeudi',
    'vendredi',
    'samedi',
];
const periods = [
    '7h-8h',
    '8h-9h',
    '9h-10h',
    '10h-11h',
    '11h-12h',
    '15h-16h',
    '16h-17h',
    '17h-18h',
];

const preparationActivities: Record<string, string> = {
    elaboration_budget: 'Élaboration avant-projet de budget',
    rencontre_conseil_ecole: 'Rencontre avec le Conseil de l’École',
    rencontre_autorites: 'Rencontre avec les autorités',
    preparation_emplois_temps: 'Préparation des emplois du temps',
    affectation_eleves_concours: 'Affectation des élèves admis aux concours',
    affectation_personnels_convenances: 'Affectation des personnels',
};

const startOfYearActivities: Record<string, string> = {
    conseil_direction: 'Conseil de direction',
    entretien_reparations: 'Entretien et réparations',
    nettoyage_domaine_scolaire: 'Nettoyage du domaine scolaire',
    conseil_gestion: 'Conseil de gestion',
    commission_recrutement: 'Commission de recrutement',
    remise_emplois_temps: 'Remise des emplois du temps',
    preparation_cahiers_registres: 'Préparation des cahiers et registres',
    conseil_etablissement: 'Conseil d’établissement',
    conseil_professeurs: 'Conseil des professeurs',
    conseil_discipline: 'Conseil de discipline',
    conseils_enseignement: 'Conseils d’enseignement',
    accueil_installation_eleves: 'Accueil et installation des élèves',
};

const secondaryLevels = [
    { niveau: '2nde', series: ['A', 'A_prime', 'C', 'C_prime'] },
    { niveau: '1ere', series: ['A', 'A_prime', 'C', 'D', 'D_prime'] },
    { niveau: 'bac_pro', series: ['1', '2'] },
    { niveau: 'tle', series: ['A', 'C', 'D'] },
];

const postPrimaryRows = ['6e', '5e', '4e', '3e'].map((niveau) => ({
    niveau,
    nombre_classes: '',
    filles: '',
    garcons: '',
}));

const secondaryRows = secondaryLevels.flatMap(({ niveau, series }) =>
    series.map((serie) => ({
        niveau,
        serie,
        nombre_classes: '',
        filles: '',
        garcons: '',
    })),
);

function buildDefaultData(
    establishment: Establishment,
    reportType: AnnualReportType,
): JsonObject {
    const keys =
        establishment.type === 'primaire' ? primarySections : secondarySections;
    const data: JsonObject = Object.fromEntries(keys.map((key) => [key, {}]));

    data.identification = {
        administrative_code: establishment.code,
        opening_act_reference: '',
    };
    data.localisation = {
        region: '',
        province: '',
        commune: '',
        arrondissement: establishment.arrondissement ?? '',
        secteur: '',
        village: '',
        distance_to_authority_km: '',
        postal_box: '',
        street: '',
        telephone: '',
        email: '',
        website: '',
        head_of_establishment: '',
        head_whatsapp: '',
        founder_name: '',
        founder_whatsapp: '',
    };

    if (establishment.type === 'primaire') {
        const levels = ['CP1', 'CP2', 'CE1', 'CE2', 'CM1', 'CM2'];
        const timetableGrid = Object.fromEntries(
            schoolDays.map((day) => [
                day,
                Object.fromEntries(
                    [
                        '7h-8h',
                        '8h-9h',
                        '9h-10h',
                        '10h-11h',
                        '11h-12h',
                        '14h-15h',
                        '15h-16h',
                        '16h-17h30',
                    ].map((period) => [period, '']),
                ),
            ]),
        );

        data.informations_generales = {
            polyvalent: false,
            conventionne: false,
            types_enseignement: [],
        };
        data.effectifs_eleves = {
            niveaux: levels.map((niveau) => ({
                niveau,
                classes_pedagogiques: '',
                filles: '',
                garcons: '',
                salles_classe: '',
            })),
            infrastructures: { batiments: '' },
        };
        data.effectifs_edi = {
            niveaux: levels.map((niveau) => ({
                niveau,
                filles: '',
                garcons: '',
            })),
        };
        data.personnel_enseignant = {
            effectif_total: { enseignantes: '', enseignants: '' },
            par_niveau: levels.map((niveau) => ({
                niveau,
                enseignantes: '',
                enseignants: '',
            })),
        };
        data.personnel_direction = {
            directeur: {
                nom_complet: '',
                sexe: 'femme',
                qualification: '',
                assure_classe: false,
            },
        };
        data.personnel_administration = { personnels: [] };
        data.personnels_appui_soutien = { fonctions: [], autres: [] };
        data.partenariats = [];
        data.organisation_etablissement = {
            devise: { existe: false, texte: '' },
            charte: false,
            reglement_interieur_specifique: false,
            projet_etablissement: false,
        };
        data.preparation_rentree = {
            activites: Object.fromEntries(
                Object.keys(preparationActivities).map((key) => [
                    key,
                    { realisee: false, date_periode: '', observations: '' },
                ]),
            ),
            autres: [],
        };
        data.deroulement_rentree = {
            activites: Object.fromEntries(
                Object.keys(startOfYearActivities).map((key) => [
                    key,
                    { realisee: false, date_periode: '', observations: '' },
                ]),
            ),
            autres: [],
            date_debut_effectif_cours: '',
        };
        data.organes_gestion = { instances: [] };
        data.organisation_pedagogique = {
            emplois_du_temps: levels.map((niveau) => ({
                niveau,
                classe: '',
                grille: structuredClone(timetableGrid),
                heures_dues: '',
                heures_assurees: '',
                enseignants_par_matiere: [],
            })),
        };
        data.difficultes_solutions = {
            domaines: Object.fromEntries(
                [
                    'pedagogique',
                    'ressources_humaines',
                    'financier',
                    'matieres_oeuvre',
                    'infrastructures_equipements',
                ].map((domaine) => [
                    domaine,
                    { difficultes: '', solutions_envisagees: '' },
                ]),
            ),
            autres: [],
        };
    } else {
        data.informations_generales = {
            types_enseignement: [],
        };
        data.effectifs_eleves = {
            post_primaire: structuredClone(postPrimaryRows),
            secondaire: structuredClone(secondaryRows),
            infrastructures: {
                salles_abri_precaire: '',
                salles_emprunt: '',
                salles_non_utilisees: '',
            },
        };
        data.effectifs_edi = {
            post_primaire: postPrimaryRows.map(({ niveau }) => ({
                niveau,
                filles: '',
                garcons: '',
            })),
            secondaire: secondaryRows.map(({ niveau, serie }) => ({
                niveau,
                serie,
                filles: '',
                garcons: '',
            })),
        };
        data.affectations_etat =
            establishment.statut === 'public'
                ? {
                      public: {
                          admissions: [
                              'entree_2nde',
                              'entree_1ere_bac_pro',
                          ].map((examen) => ({
                              examen,
                              affectes_commission: '',
                              recus_transfert: '',
                              presents_15_novembre: '',
                          })),
                      },
                  }
                : {
                      prive: {
                          post_primaire: postPrimaryRows.map(({ niveau }) => ({
                              niveau,
                              anciens: { filles: '', garcons: '' },
                              nouveaux: { filles: '', garcons: '' },
                          })),
                          secondaire: secondaryRows
                              .filter(
                                  ({ niveau, serie }) =>
                                      ['2nde', '1ere', 'tle'].includes(
                                          niveau,
                                      ) && ['A', 'C', 'D'].includes(serie),
                              )
                              .map(({ niveau, serie }) => ({
                                  niveau,
                                  serie,
                                  anciens: { filles: '', garcons: '' },
                                  nouveaux: { filles: '', garcons: '' },
                              })),
                      },
                  };

        data.personnel_enseignant = {
            public: [],
            prive: [],
        };
        data.personnel_direction = { public: [], prive: [] };
        data.personnel_administration = { public: [], prive: [] };
        const specificCategories = [
            'bibliothecaires',
            'techniciens_superieurs_labo_atelier',
            'laborantins',
            'agents_action_sociale',
            'personnel_medico_scolaire',
        ];
        data.personnels_specifiques = {
            public: Object.fromEntries(
                specificCategories.map((key) => [
                    key,
                    { femmes: '', hommes: '' },
                ]),
            ),
            prive: Object.fromEntries(
                specificCategories.map((key) => [
                    key,
                    { femmes: '', hommes: '' },
                ]),
            ),
        };
        const supportStatuses = [
            'agent_public',
            'agent_communal',
            'contractuel_volontaire',
        ];
        const supportJobs = [
            'gardien_vigile',
            'agent_liaison',
            'cantiniere',
            'chauffeur',
            'reprographe',
            'manoeuvre',
        ];
        const supportTemplate = Object.fromEntries(
            supportStatuses.map((status) => [
                status,
                {
                    ...Object.fromEntries(
                        supportJobs.map((job) => [
                            job,
                            { femmes: '', hommes: '' },
                        ]),
                    ),
                    autres: [],
                },
            ]),
        );
        data.personnels_appui_soutien = {
            public: structuredClone(supportTemplate),
            prive: structuredClone(supportTemplate),
        };
        data.effectifs_eleves = {
            ...(data.effectifs_eleves as JsonObject),
            infrastructures: {
                salles_abri_precaire: '',
                salles_emprunt: '',
                salles_non_utilisees: '',
            },
        };
        data.organisation_pedagogique = { emplois_du_temps: [] };
        data.fiches_professeurs = { professeurs: [] };
        data.professeurs_principaux = { professeurs: [] };
        data.matieres_specifiques = { matieres: [] };
        data.cours_soir = {
            existe: false,
            annee_ouverture: '',
            reference: '',
            organisateur: '',
            autre_organisateur: '',
            denomination: '',
            directeur_nom_complet: '',
            directeur_contact: '',
            effectifs: [],
        };
        data.preparation_rentree = {
            activites: Object.fromEntries(
                Object.keys(preparationActivities).map((key) => [
                    key,
                    { realisee: false, date_periode: '', observations: '' },
                ]),
            ),
            autres: [],
        };
        data.deroulement_rentree = {
            activites: Object.fromEntries(
                Object.keys(startOfYearActivities).map((key) => [
                    key,
                    { realisee: false, date_periode: '', observations: '' },
                ]),
            ),
            autres: [],
            date_debut_effectif_cours: '',
        };
        data.organes_gestion = {
            instances: [
                'Conseil de gestion',
                'Conseil de direction',
                "Conseil d'etablissement",
                'Conseil des prof.',
                'Conseil de discipline',
                "Conseils d'enseignement",
                'Conseils de classe',
                'Commission RCE',
            ].map((nom) => ({ nom, existe: false, motif_absence: '' })),
            structures: [],
        };
        data.difficultes_solutions = {
            domaines: Object.fromEntries(
                [
                    'pedagogique',
                    'ressources_humaines',
                    'financier',
                    'matieres_oeuvre',
                    'infrastructures_equipements',
                ].map((domaine) => [
                    domaine,
                    { difficultes: '', solutions_envisagees: '' },
                ]),
            ),
            autres: [],
        };
        data.partenariats = [];
        data.organisation_etablissement = {
            devise: { existe: false, texte: '' },
            charte: false,
            reglement_interieur_specifique: false,
            projet_etablissement: false,
        };
        data.eleves_metiers = { metiers: [] };
        data.resultats_concours = {
            concours: [
                'entree_2nde',
                'entree_1ere_bep',
                'entree_1ere_bac_pro',
            ].map((concours) => ({
                concours,
                inscrits: { filles: '', garcons: '' },
                presents: { filles: '', garcons: '' },
                admis: { filles: '', garcons: '' },
            })),
        };
    }

    if (establishment.statut === 'public') {
        const revenueKeys = [
            'frais_participation_scolarite',
            'autres_contributions_ce',
            'subvention_vacation',
            'subventions_collectivites_territoriales',
            'autres_recettes',
        ];
        const expenseKeys = [
            'reversement_10_pourcent_dr_dp',
            'salaires_personnel',
            'frais_vacation',
            'investissements_equipements',
            'autres_charges',
        ];
        data.situation_financiere = Object.fromEntries(
            ['exercice_precedent', 'exercice_en_cours'].map((year) => [
                year,
                {
                    recettes: Object.fromEntries(
                        revenueKeys.map((key) => [key, '']),
                    ),
                    depenses: Object.fromEntries(
                        expenseKeys.map((key) => [key, '']),
                    ),
                },
            ]),
        );
    }

    if (reportType === 'sortie') {
        data.resultats_examens = { examens: [] };
    }

    return data;
}

function humanize(key: string): string {
    if (fieldTitles[key]) {
        return fieldTitles[key];
    }

    return key
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (letter) => letter.toLocaleUpperCase('fr-FR'));
}

function formatDeadline(value: string): string {
    return new Intl.DateTimeFormat('fr-FR', {
        dateStyle: 'long',
        timeStyle: 'short',
    }).format(new Date(value));
}

function setAtPath(
    value: JsonObject,
    path: string[],
    nextValue: unknown,
): JsonObject {
    if (path.length === 0) {
        return value;
    }

    const [head, ...tail] = path;
    const current = value[head];

    if (tail.length === 0) {
        return { ...value, [head]: nextValue };
    }

    if (Array.isArray(current)) {
        const index = Number(tail[0]);
        if (Number.isInteger(index)) {
            const nextArray = [...current];
            nextArray[index] = setAtPath(
                (nextArray[index] as JsonObject) ?? {},
                tail.slice(1),
                nextValue,
            );

            return { ...value, [head]: nextArray };
        }
    }

    const nextObject =
        current && typeof current === 'object' && !Array.isArray(current)
            ? (current as JsonObject)
            : {};

    return {
        ...value,
        [head]: setAtPath(nextObject, tail, nextValue),
    };
}

function rowTemplate(
    path: string[],
    establishmentStatus: Establishment['statut'],
    establishmentType: Establishment['type'],
): unknown {
    const key = path.join('.');

    if (key.endsWith('informations_generales.types_enseignement')) {
        return {
            type: 'laic',
            polyvalent: false,
            ...(establishmentStatus === 'prive' ? { conventionne: false } : {}),
        };
    }
    if (key.endsWith('partenariats')) {
        return {
            type: '',
            denomination: '',
            domaines_action: '',
            date_mise_en_oeuvre: '',
            responsable: '',
            contact: '',
        };
    }
    if (key.endsWith('eleves_metiers.metiers')) {
        return { metier: '', filles: '', garcons: '' };
    }
    if (key.endsWith('effectifs_eleves.niveaux')) {
        return {
            niveau: 'CP1',
            classes_pedagogiques: '',
            filles: '',
            garcons: '',
            salles_classe: '',
        };
    }
    if (key.endsWith('effectifs_eleves.post_primaire')) {
        return { niveau: '6e', nombre_classes: '', filles: '', garcons: '' };
    }
    if (key.endsWith('effectifs_eleves.secondaire')) {
        return {
            niveau: '2nde',
            serie: 'A',
            nombre_classes: '',
            filles: '',
            garcons: '',
        };
    }
    if (key.endsWith('effectifs_edi.niveaux')) {
        return { niveau: 'CP1', filles: '', garcons: '' };
    }
    if (key.endsWith('effectifs_edi.post_primaire')) {
        return { niveau: '6e', filles: '', garcons: '' };
    }
    if (key.endsWith('effectifs_edi.secondaire')) {
        return { niveau: '2nde', serie: 'A', filles: '', garcons: '' };
    }
    if (key.endsWith('personnel_enseignant.par_niveau')) {
        return { niveau: 'CP1', enseignantes: '', enseignants: '' };
    }
    if (key.endsWith('organes_gestion.structures')) {
        return { categorie: 'statutaire', nom: '', membres: [] };
    }
    if (key.endsWith('.membres')) {
        return { nom_complet: '', titre: '', statut: '', contact: '' };
    }
    if (key.endsWith('organisation_pedagogique.emplois_du_temps')) {
        const timetablePeriods =
            establishmentType === 'primaire'
                ? [
                      '7h-8h',
                      '8h-9h',
                      '9h-10h',
                      '10h-11h',
                      '11h-12h',
                      '14h-15h',
                      '15h-16h',
                      '16h-17h30',
                  ]
                : periods;
        return {
            niveau: establishmentType === 'primaire' ? 'CP1' : '6e',
            serie: 'A',
            classe: '',
            grille: Object.fromEntries(
                schoolDays.map((day) => [
                    day,
                    Object.fromEntries(
                        timetablePeriods.map((period) => [period, '']),
                    ),
                ]),
            ),
        };
    }
    if (key.endsWith('fiches_professeurs.professeurs')) {
        return {
            nom_complet: '',
            matricule: '',
            contact: '',
            date_naissance: '',
            lieu_naissance: '',
            sexe: 'femme',
            disciplines_enseignees: [],
            titre_capacite: '',
            diplome_plus_eleve: '',
            date_prise_service_etablissement: '',
            date_entree_fonction_publique: '',
            reference_autorisation_enseigner: '',
            statut: 'fonctionnaire',
            second_etablissement: '',
            emploi_du_temps: {
                grille: Object.fromEntries(
                    schoolDays.map((day) => [
                        day,
                        Object.fromEntries(
                            periods.map((period) => [period, '']),
                        ),
                    ]),
                ),
                heures_dues: '',
                heures_assurees: '',
            },
        };
    }
    if (key.endsWith('professeurs_principaux.professeurs')) {
        return { classe: '', nom_complet: '' };
    }
    if (key.endsWith('matieres_specifiques.matieres')) {
        return '';
    }
    if (key.endsWith('cours_soir.effectifs')) {
        return {
            niveau: '6e',
            serie: '',
            nombre_classes: '',
            filles: '',
            garcons: '',
        };
    }
    if (key.endsWith('resultats_examens.examens')) {
        return {
            examen: '',
            presentes: { filles: '', garcons: '' },
            admis: { filles: '', garcons: '' },
        };
    }
    if (key.endsWith('difficultes_solutions.autres')) {
        return { domaine: '', difficultes: '', solutions_envisagees: '' };
    }
    if (
        key.endsWith('preparation_rentree.autres') ||
        key.endsWith('deroulement_rentree.autres')
    ) {
        return {
            activite: '',
            realisee: false,
            date_periode: '',
            observations: '',
        };
    }
    if (key.endsWith('resultats_concours.concours')) {
        return {
            concours: 'entree_2nde',
            inscrits: { filles: '', garcons: '' },
            presents: { filles: '', garcons: '' },
            admis: { filles: '', garcons: '' },
        };
    }
    if (
        key.endsWith('personnel_enseignant.public') ||
        key.endsWith('personnel_enseignant.prive')
    ) {
        return {
            discipline: '',
            permanents: { femmes: '', hommes: '' },
            non_permanents: { femmes: '', hommes: '' },
            vacataires: { femmes: '', hommes: '' },
            postes_a_pourvoir: '',
        };
    }
    if (
        key.endsWith('personnel_direction.public') ||
        key.endsWith('personnel_direction.prive')
    ) {
        return {
            fonction: '',
            nom_complet: '',
            sexe: 'femme',
            titre_capacite: '',
            disciplines_enseignees: [],
            observations: '',
        };
    }
    if (
        key.endsWith('personnel_administration.public') ||
        key.endsWith('personnel_administration.prive')
    ) {
        return {
            fonction: '',
            ...(key.endsWith('.public')
                ? {
                      fonctionnaire: { femmes: '', hommes: '' },
                      snd: { femmes: '', hommes: '' },
                  }
                : { permanent: { femmes: '', hommes: '' } }),
            cooperant: { femmes: '', hommes: '' },
            benevole: { femmes: '', hommes: '' },
            contractuel_etablissement: { femmes: '', hommes: '' },
            autres: { femmes: '', hommes: '' },
            postes_a_pourvoir: '',
        };
    }
    if (key.endsWith('personnel_administration.personnels')) {
        return { fonction: '', femmes: '', hommes: '' };
    }
    if (key.endsWith('disciplines_enseignees')) {
        return '';
    }
    if (key.endsWith('personnels_appui_soutien.fonctions')) {
        return { fonction: 'gardien_vigile', femmes: '', hommes: '' };
    }
    if (key.endsWith('personnels_appui_soutien.autres')) {
        return { designation: '', femmes: '', hommes: '' };
    }
    if (key.endsWith('organes_gestion.instances')) {
        return establishmentType === 'primaire'
            ? { nom: '', existe: false, motif_absence: '', membres: [] }
            : { nom: '', existe: false, motif_absence: '' };
    }
    if (
        key.endsWith(
            'organisation_pedagogique.emplois_du_temps.enseignants_par_matiere',
        )
    ) {
        return { matiere: '', enseignant: '' };
    }
    if (key.endsWith('affectations_etat.public.admissions')) {
        return {
            examen: 'entree_2nde',
            affectes_commission: '',
            recus_transfert: '',
            presents_15_novembre: '',
        };
    }
    if (key.endsWith('affectations_etat.prive.post_primaire')) {
        return {
            niveau: '6e',
            anciens: { filles: '', garcons: '' },
            nouveaux: { filles: '', garcons: '' },
        };
    }
    if (key.endsWith('affectations_etat.prive.secondaire')) {
        return {
            niveau: '2nde',
            serie: 'A',
            anciens: { filles: '', garcons: '' },
            nouveaux: { filles: '', garcons: '' },
        };
    }

    return {};
}

function inputType(key: string): 'number' | 'date' | 'text' {
    if (
        [
            'filles',
            'garcons',
            'hommes',
            'femmes',
            'nombre_classes',
            'classes_pedagogiques',
            'salles_classe',
            'salles_abri_precaire',
            'salles_emprunt',
            'salles_non_utilisees',
            'distance_to_authority_km',
            'heures_dues',
            'heures_assurees',
            'postes_a_pourvoir',
            'annee_ouverture',
            'affectes_commission',
            'recus_transfert',
            'presents_15_novembre',
            'frais_participation_scolarite',
            'autres_contributions_ce',
            'subvention_vacation',
            'subventions_collectivites_territoriales',
            'autres_recettes',
            'reversement_10_pourcent_dr_dp',
            'salaires_personnel',
            'frais_vacation',
            'investissements_equipements',
            'autres_charges',
        ].includes(key)
    ) {
        return 'number';
    }

    if (key.startsWith('date_')) {
        return 'date';
    }

    return 'text';
}

function choicesFor(
    key: string,
    path: string[],
    establishmentType: Establishment['type'],
): string[] | null {
    if (key === 'sexe') {
        return ['femme', 'homme'];
    }
    if (key === 'categorie') {
        return ['statutaire', 'autre'];
    }
    if (key === 'organisateur') {
        return ['syndicat', 'association', 'fondateur', 'autres'];
    }
    if (key === 'statut' && path.includes('fiches_professeurs')) {
        return [
            'fonctionnaire',
            'contractuel_etablissement',
            'stagiaire',
            'snd',
            'vacataire',
            'permanent',
            'cooperant',
            'autres',
        ];
    }
    if (key === 'type' && path.includes('types_enseignement')) {
        return [
            'laic',
            'franco_arabe',
            'catholique',
            'protestant',
            'islamique',
        ];
    }
    if (key === 'niveau') {
        if (establishmentType === 'primaire') {
            return ['CP1', 'CP2', 'CE1', 'CE2', 'CM1', 'CM2'];
        }
        if (path.includes('post_primaire')) {
            return ['6e', '5e', '4e', '3e'];
        }
        if (path.includes('secondaire')) {
            return ['2nde', '1ere', 'bac_pro', 'tle'];
        }
        return ['6e', '5e', '4e', '3e', '2nde', '1ere', 'bac_pro', 'tle'];
    }
    if (key === 'serie') {
        if (path.includes('affectations_etat')) {
            return ['A', 'C', 'D'];
        }
        return ['A', 'A_prime', 'C', 'C_prime', 'D', 'D_prime', '1', '2'];
    }
    if (key === 'examen' && path.includes('affectations_etat')) {
        return ['entree_6e', 'entree_2nde', 'entree_1ere_bac_pro'];
    }
    if (key === 'concours') {
        return ['entree_2nde', 'entree_1ere_bep', 'entree_1ere_bac_pro'];
    }

    return null;
}

function cleanReportData(value: unknown, key = ''): unknown {
    if (Array.isArray(value)) {
        return value
            .map((item) => cleanReportData(item))
            .filter((item) => item !== undefined);
    }

    if (value && typeof value === 'object') {
        const entries = Object.entries(value as JsonObject)
            .map(
                ([nestedKey, nestedValue]) =>
                    [
                        nestedKey,
                        cleanReportData(nestedValue, nestedKey),
                    ] as const,
            )
            .filter(([, nestedValue]) => nestedValue !== undefined);

        return Object.fromEntries(entries);
    }

    if (typeof value === 'string' && value.trim() === '') {
        return undefined;
    }

    if (typeof value === 'string' && inputType(key) === 'number') {
        const number = Number(value);
        return Number.isFinite(number) ? number : undefined;
    }

    return value;
}

function rowLabel(item: unknown, index: number, title: string): string {
    if (item && typeof item === 'object') {
        const row = item as JsonObject;
        for (const key of ['niveau', 'nom', 'fonction']) {
            const value = row[key];
            if (typeof value === 'string') {
                return humanize(value);
            }
        }
    }

    return `${title} ${index + 1}`;
}

function DataNode({
    value,
    path,
    establishmentStatus,
    establishmentType,
    onChange,
}: {
    value: unknown;
    path: string[];
    establishmentStatus: Establishment['statut'];
    establishmentType: Establishment['type'];
    onChange: (path: string[], value: unknown) => void;
}) {
    const key = path.at(-1) ?? '';
    const label = humanize(key);

    if (typeof value === 'boolean') {
        return (
            <label className="flex min-h-9 items-center gap-2 text-sm">
                <input
                    type="checkbox"
                    checked={value}
                    onChange={(event) => onChange(path, event.target.checked)}
                />
                {label}
            </label>
        );
    }

    if (Array.isArray(value)) {
        const template = rowTemplate(
            path,
            establishmentStatus,
            establishmentType,
        );
        const title = humanize(key);

        return (
            <fieldset className="flex flex-col gap-3 rounded-md border p-3">
                <legend className="px-1 text-sm font-medium">{title}</legend>
                {value.map((item, index) => (
                    <div
                        key={`${path.join('.')}-${index}`}
                        className="flex flex-col gap-2 rounded-md bg-muted/30 p-3"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-sm font-medium">
                                {rowLabel(item, index, title)}
                            </p>
                            <Button
                                type="button"
                                size="icon"
                                variant="ghost"
                                aria-label={`Supprimer ${title} ${index + 1}`}
                                onClick={() =>
                                    onChange(
                                        path,
                                        value.filter(
                                            (_, rowIndex) => rowIndex !== index,
                                        ),
                                    )
                                }
                            >
                                <Trash2 />
                            </Button>
                        </div>
                        {item && typeof item === 'object' ? (
                            <DataNode
                                value={item}
                                path={[...path, String(index)]}
                                establishmentStatus={establishmentStatus}
                                establishmentType={establishmentType}
                                onChange={onChange}
                            />
                        ) : (
                            <Input
                                value={typeof item === 'string' ? item : ''}
                                onChange={(event) => {
                                    const next = [...value];
                                    next[index] = event.target.value;
                                    onChange(path, next);
                                }}
                            />
                        )}
                    </div>
                ))}
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    className="self-start"
                    onClick={() =>
                        onChange(path, [...value, structuredClone(template)])
                    }
                >
                    <Plus /> Ajouter une ligne
                </Button>
            </fieldset>
        );
    }

    if (value && typeof value === 'object') {
        const entries = Object.entries(value as JsonObject);

        return (
            <div className="grid gap-3 sm:grid-cols-2">
                {entries.map(([childKey, childValue]) => {
                    const childPath = [...path, childKey];
                    const options = choicesFor(
                        childKey,
                        childPath,
                        establishmentType,
                    );

                    if (options) {
                        return (
                            <div
                                key={childKey}
                                className="flex flex-col gap-1.5"
                            >
                                <Label>{humanize(childKey)}</Label>
                                <select
                                    className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                                    value={
                                        typeof childValue === 'string' ||
                                        typeof childValue === 'number'
                                            ? String(childValue)
                                            : ''
                                    }
                                    onChange={(event) =>
                                        onChange(childPath, event.target.value)
                                    }
                                >
                                    <option value="">Choisir</option>
                                    {options.map((option) => (
                                        <option key={option} value={option}>
                                            {humanize(option)}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        );
                    }

                    return (
                        <div key={childKey} className="flex flex-col gap-1.5">
                            <Label>{humanize(childKey)}</Label>
                            <DataNode
                                value={childValue}
                                path={childPath}
                                establishmentStatus={establishmentStatus}
                                establishmentType={establishmentType}
                                onChange={onChange}
                            />
                        </div>
                    );
                })}
            </div>
        );
    }

    const type = inputType(key);
    const options = choicesFor(key, path, establishmentType);
    if (options) {
        return (
            <div className="flex flex-col gap-1.5">
                <Label>{label}</Label>
                <select
                    className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    value={typeof value === 'string' ? value : ''}
                    onChange={(event) => onChange(path, event.target.value)}
                >
                    <option value="">Choisir</option>
                    {options.map((option) => (
                        <option key={option} value={option}>
                            {humanize(option)}
                        </option>
                    ))}
                </select>
            </div>
        );
    }

    if (
        [
            'observations',
            'difficultes',
            'solutions_envisagees',
            'domaines_action',
        ].includes(key)
    ) {
        return (
            <textarea
                className="min-h-20 rounded-md border border-input bg-background px-3 py-2 text-sm"
                value={typeof value === 'string' ? value : ''}
                onChange={(event) => onChange(path, event.target.value)}
            />
        );
    }

    return (
        <Input
            type={type}
            min={type === 'number' ? 0 : undefined}
            step={key === 'distance_to_authority_km' ? '0.1' : undefined}
            value={
                typeof value === 'string' || typeof value === 'number'
                    ? value
                    : ''
            }
            onChange={(event) => onChange(path, event.target.value)}
        />
    );
}

export function AnnualReportEntryForm({
    report,
    onSaved,
    onCancel,
}: {
    report: ReportDocument | null;
    onSaved: (reportId: number) => void;
    onCancel: () => void;
}) {
    const [establishments, setEstablishments] = useState<Establishment[]>([]);
    const [establishmentPage, setEstablishmentPage] = useState(1);
    const [lastEstablishmentPage, setLastEstablishmentPage] = useState(1);
    const [selectedEstablishmentId, setSelectedEstablishmentId] = useState('');
    const [schoolYear, setSchoolYear] = useState('');
    const [reportType, setReportType] = useState<AnnualReportType>('rentree');
    const [formMessage, setFormMessage] = useState('');
    const [formErrors, setFormErrors] = useState<Record<string, string>>({});
    const [data, setData] = useState<JsonObject>({});
    const [deadlineStatus, setDeadlineStatus] =
        useState<CurrentDeadlineResponse | null>(null);
    const [deadlineError, setDeadlineError] = useState('');

    const establishmentRequest = useHttp<
        Record<string, never>,
        Paginated<Establishment>
    >({});
    const createRequest = useHttp<
        {
            school_year: string;
            report_type: AnnualReportType;
            data: object;
        },
        ApiEnvelope<ReportDocument>
    >({ school_year: '', report_type: 'rentree', data: {} });
    const updateRequest = useHttp<
        { data: object },
        ApiEnvelope<ReportDocument>
    >({ data: {} });
    const deadlineRequest = useHttp<
        Record<string, string>,
        CurrentDeadlineResponse
    >({});

    const deadlineSchoolYear = report?.school_year ?? schoolYear;
    const deadlineReportType = report?.report_type ?? reportType;
    const selectedEstablishment = useMemo(
        () =>
            establishments.find(
                (establishment) =>
                    String(establishment.id) === selectedEstablishmentId,
            ) ?? null,
        [establishments, selectedEstablishmentId],
    );
    const establishmentStatus =
        selectedEstablishment?.statut ?? report?.etablissement.statut ?? null;
    const establishmentType =
        selectedEstablishment?.type ??
        report?.etablissement.type ??
        'secondaire';

    const loadEstablishments = useCallback(
        async (page: number) => {
            await establishmentRequest.get(
                establishmentsIndex.url({ query: { page } }),
                {
                    onSuccess: (response) => {
                        setEstablishments(response.data);
                        setEstablishmentPage(response.current_page);
                        setLastEstablishmentPage(response.last_page);
                    },
                    onHttpException: () =>
                        setFormMessage(
                            'Tes établissements ne peuvent pas être chargés.',
                        ),
                    onNetworkError: () =>
                        setFormMessage(
                            'Connexion impossible. Réessaie dans quelques instants.',
                        ),
                },
            );
        },
        [establishmentRequest.get],
    );

    useEffect(() => {
        if (!report) {
            void loadEstablishments(1);
            setSchoolYear(
                `${new Date().getFullYear()}-${new Date().getFullYear() + 1}`,
            );
        } else {
            setSchoolYear(report.school_year);
            setReportType(report.report_type);
            setSelectedEstablishmentId(String(report.etablissement.id));
            setData(structuredClone(report.data));
        }
    }, [loadEstablishments, report]);

    useEffect(() => {
        if (!report && !selectedEstablishmentId && establishments[0]) {
            setSelectedEstablishmentId(String(establishments[0].id));
        }
    }, [establishments, report, selectedEstablishmentId]);

    useEffect(() => {
        if (!report && selectedEstablishment) {
            setData(buildDefaultData(selectedEstablishment, reportType));
        }
    }, [report, selectedEstablishment]);

    useEffect(() => {
        let isCurrentRequest = true;
        setDeadlineStatus(null);
        setDeadlineError('');

        if (!/^\d{4}-\d{4}$/.test(deadlineSchoolYear)) {
            return () => {
                isCurrentRequest = false;
                deadlineRequest.cancel();
            };
        }

        void deadlineRequest.get(
            getCurrentDeadline.url({
                query: {
                    school_year: deadlineSchoolYear,
                    report_type: deadlineReportType,
                },
            }),
            {
                onSuccess: (response) => {
                    if (isCurrentRequest) {
                        setDeadlineStatus(response);
                    }
                },
                onError: () => {
                    if (isCurrentRequest) {
                        setDeadlineError(
                            'L’échéance de dépôt ne peut pas être vérifiée.',
                        );
                    }
                },
                onHttpException: () => {
                    if (isCurrentRequest) {
                        setDeadlineError(
                            'L’échéance de dépôt ne peut pas être vérifiée.',
                        );
                    }
                },
                onNetworkError: () => {
                    if (isCurrentRequest) {
                        setDeadlineError(
                            'Connexion impossible pour vérifier l’échéance.',
                        );
                    }
                },
            },
        );

        return () => {
            isCurrentRequest = false;
            deadlineRequest.cancel();
        };
    }, [
        deadlineRequest.cancel,
        deadlineRequest.get,
        deadlineReportType,
        deadlineSchoolYear,
    ]);

    function updatePath(path: string[], nextValue: unknown): void {
        setData((previousData) => setAtPath(previousData, path, nextValue));
    }

    function submitDraft(event: React.FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        setFormMessage('');
        setFormErrors({});

        const payloadData = cleanReportData(data) as JsonObject;

        if (report) {
            updateRequest.setData({ data: payloadData });
            void updateRequest.put(updateAnnualReport.url(report.id), {
                onSuccess: () => {
                    setFormMessage('Le brouillon a été enregistré.');
                    onSaved(report.id);
                },
                onError: (errors) => {
                    setFormErrors(errors);
                    setFormMessage(
                        errors.data ??
                            errors.deadline ??
                            'Vérifie les champs signalés avant d’enregistrer.',
                    );
                },
                onHttpException: () =>
                    setFormMessage(
                        'Le brouillon ne peut pas être enregistré à cette étape.',
                    ),
                onNetworkError: () =>
                    setFormMessage(
                        'Connexion impossible. Vérifie le serveur puis réessaie.',
                    ),
            });

            return;
        }

        if (!selectedEstablishment) {
            setFormMessage(
                'Sélectionne un établissement avant de créer le rapport.',
            );

            return;
        }

        createRequest.setData({
            school_year: schoolYear,
            report_type: reportType,
            data: payloadData,
        });
        void createRequest.post(
            createAnnualReport.url(Number(selectedEstablishmentId)),
            {
                onSuccess: (response) => onSaved(response.data.id),
                onError: (errors) => {
                    setFormErrors(errors);
                    setFormMessage(
                        errors.school_year ??
                            errors.report_type ??
                            errors.data ??
                            'Le brouillon ne peut pas être créé.',
                    );
                },
                onHttpException: () =>
                    setFormMessage(
                        'Le brouillon ne peut pas être créé. Vérifie l’échéance de dépôt.',
                    ),
                onNetworkError: () =>
                    setFormMessage(
                        'Connexion impossible. Vérifie le serveur puis réessaie.',
                    ),
            },
        );
    }

    const sections = Object.entries(data);
    const processing = report
        ? updateRequest.processing
        : createRequest.processing;

    return (
        <Card>
            <CardHeader>
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <CardTitle>
                            {report
                                ? 'Modifier le brouillon'
                                : 'Nouveau rapport annuel'}
                        </CardTitle>
                        <CardDescription>
                            Saisie organisée selon le formulaire officiel de
                            rapport de rentrée.
                        </CardDescription>
                    </div>
                    <Button type="button" variant="ghost" onClick={onCancel}>
                        <X /> Fermer
                    </Button>
                </div>
            </CardHeader>
            <CardContent className="flex flex-col gap-5">
                <form className="flex flex-col gap-5" onSubmit={submitDraft}>
                    <div className="grid gap-4 rounded-md border p-4 md:grid-cols-3">
                        {!report && (
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="report-establishment">
                                    Établissement
                                </Label>
                                <select
                                    id="report-establishment"
                                    className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                                    value={selectedEstablishmentId}
                                    onChange={(event) =>
                                        setSelectedEstablishmentId(
                                            event.target.value,
                                        )
                                    }
                                    disabled={establishmentRequest.processing}
                                    required
                                >
                                    {establishments.map((establishment) => (
                                        <option
                                            key={establishment.id}
                                            value={establishment.id}
                                        >
                                            {establishment.nom} ·{' '}
                                            {establishment.code}
                                        </option>
                                    ))}
                                </select>
                                {lastEstablishmentPage > 1 && (
                                    <div className="flex items-center justify-between gap-2 text-xs">
                                        <span>
                                            Page {establishmentPage} sur{' '}
                                            {lastEstablishmentPage}
                                        </span>
                                        <div className="flex gap-1">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={
                                                    establishmentPage <= 1 ||
                                                    establishmentRequest.processing
                                                }
                                                onClick={() =>
                                                    void loadEstablishments(
                                                        establishmentPage - 1,
                                                    )
                                                }
                                            >
                                                Précédent
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={
                                                    establishmentPage >=
                                                        lastEstablishmentPage ||
                                                    establishmentRequest.processing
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
                                )}
                            </div>
                        )}
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="report-school-year">
                                Année scolaire
                            </Label>
                            <Input
                                id="report-school-year"
                                placeholder="2026-2027"
                                pattern="\d{4}-\d{4}"
                                value={schoolYear}
                                disabled={report !== null}
                                onChange={(event) =>
                                    setSchoolYear(event.target.value)
                                }
                                required
                            />
                            {formErrors.school_year && (
                                <p className="text-sm text-destructive">
                                    {formErrors.school_year}
                                </p>
                            )}
                        </div>
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="report-type-select">
                                Type de rapport
                            </Label>
                            <select
                                id="report-type-select"
                                className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                                value={reportType}
                                disabled={report !== null}
                                onChange={(event) => {
                                    const nextReportType = event.target
                                        .value as AnnualReportType;
                                    setReportType(nextReportType);
                                    if (selectedEstablishment) {
                                        setData((previousData) => {
                                            const nextData = {
                                                ...previousData,
                                            };
                                            if (nextReportType === 'sortie') {
                                                const defaultData =
                                                    buildDefaultData(
                                                        selectedEstablishment,
                                                        nextReportType,
                                                    );
                                                nextData.resultats_examens =
                                                    previousData.resultats_examens ??
                                                    defaultData.resultats_examens;
                                            } else {
                                                delete nextData.resultats_examens;
                                            }

                                            return nextData;
                                        });
                                    }
                                }}
                            >
                                <option value="rentree">
                                    Rapport de rentrée
                                </option>
                                <option value="sortie">
                                    Rapport de sortie
                                </option>
                            </select>
                        </div>
                    </div>

                    {deadlineError ? (
                        <p role="alert" className="text-sm text-destructive">
                            {deadlineError}
                        </p>
                    ) : deadlineRequest.processing ? (
                        <p
                            role="status"
                            className="text-sm text-muted-foreground"
                        >
                            Vérification de l’échéance…
                        </p>
                    ) : deadlineStatus ? (
                        <div
                            role="status"
                            className="flex flex-wrap items-center gap-2 rounded-md border p-3 text-sm"
                        >
                            {deadlineStatus.data === null ? (
                                <>
                                    <Badge variant="destructive">Fermé</Badge>
                                    <span>
                                        Aucune échéance active. Le brouillon
                                        reste enregistrable, mais le rapport ne
                                        pourra pas être transmis.
                                    </span>
                                </>
                            ) : deadlineStatus.is_submission_open ? (
                                <>
                                    <Badge>Ouvert</Badge>
                                    <span>
                                        {deadlineStatus.is_overdue
                                            ? `Dépôt rouvert après l’échéance initiale du ${formatDeadline(deadlineStatus.data.due_at)}.`
                                            : `Dépôt ouvert jusqu’au ${formatDeadline(deadlineStatus.data.due_at)}.`}
                                    </span>
                                </>
                            ) : (
                                <>
                                    <Badge variant="destructive">Fermé</Badge>
                                    <span>
                                        Dépôt fermé depuis le{' '}
                                        {formatDeadline(
                                            deadlineStatus.data.due_at,
                                        )}
                                        . Le brouillon reste enregistrable;
                                        contacte l’administration pour une
                                        réouverture.
                                    </span>
                                </>
                            )}
                        </div>
                    ) : null}

                    {selectedEstablishment?.type === 'primaire' && (
                        <p className="rounded-md border border-amber-500/40 bg-amber-500/10 p-3 text-sm">
                            Le document Word fourni concerne l’enseignement
                            secondaire. La structure primaire est distincte ;
                            cette saisie applique les rubriques et règles
                            propres au primaire côté serveur.
                        </p>
                    )}

                    {sections.map(([sectionKey, sectionValue]) => (
                        <details
                            key={sectionKey}
                            className="rounded-md border"
                            open={false}
                        >
                            <summary className="cursor-pointer px-4 py-3 font-semibold">
                                {reportSectionTitles[sectionKey] ??
                                    humanize(sectionKey)}
                            </summary>
                            <div className="flex flex-col gap-3 border-t p-4">
                                <DataNode
                                    value={sectionValue}
                                    path={[sectionKey]}
                                    establishmentStatus={establishmentStatus}
                                    establishmentType={establishmentType}
                                    onChange={updatePath}
                                />
                                {formErrors[`data.${sectionKey}`] && (
                                    <p className="text-sm text-destructive">
                                        {formErrors[`data.${sectionKey}`]}
                                    </p>
                                )}
                            </div>
                        </details>
                    ))}

                    {formMessage && (
                        <p role="alert" className="text-sm text-destructive">
                            {formMessage}
                        </p>
                    )}

                    {!report && establishments.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            {establishmentRequest.processing
                                ? 'Chargement des établissements…'
                                : 'Aucun établissement ne t’est attribué.'}
                        </p>
                    )}

                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            disabled={
                                processing ||
                                (!report && !selectedEstablishment)
                            }
                        >
                            <Save />
                            {processing
                                ? 'Enregistrement…'
                                : report
                                  ? 'Enregistrer le brouillon'
                                  : 'Créer le brouillon'}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onCancel}
                        >
                            Annuler
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}
