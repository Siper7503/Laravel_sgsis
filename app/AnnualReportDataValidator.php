<?php

namespace App;

use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class AnnualReportDataValidator
{
    private const CONCOURS = [
        'entree_2nde',
        'entree_1ere_bep',
        'entree_1ere_bac_pro',
    ];

    private const PUBLIC_ADMINISTRATION_STATUSES = [
        'fonctionnaire',
        'snd',
        'cooperant',
        'benevole',
        'contractuel_etablissement',
        'autres',
    ];

    private const PRIVATE_ADMINISTRATION_STATUSES = [
        'permanent',
        'cooperant',
        'benevole',
        'contractuel_etablissement',
        'autres',
    ];

    private const SPECIFIC_STAFF_CATEGORIES = [
        'bibliothecaires',
        'techniciens_superieurs_labo_atelier',
        'laborantins',
        'agents_action_sociale',
        'personnel_medico_scolaire',
    ];

    private const SUPPORT_STAFF_STATUSES = [
        'agent_public',
        'agent_communal',
        'contractuel_volontaire',
    ];

    private const SUPPORT_STAFF_JOBS = [
        'gardien_vigile',
        'agent_liaison',
        'cantiniere',
        'chauffeur',
        'reprographe',
        'manoeuvre',
    ];

    private const PREPARATION_ACTIVITIES = [
        'elaboration_budget',
        'rencontre_conseil_ecole',
        'rencontre_autorites',
        'preparation_emplois_temps',
        'affectation_eleves_concours',
        'affectation_personnels_convenances',
    ];

    private const START_OF_YEAR_ACTIVITIES = [
        'conseil_direction',
        'entretien_reparations',
        'nettoyage_domaine_scolaire',
        'conseil_gestion',
        'commission_recrutement',
        'remise_emplois_temps',
        'preparation_cahiers_registres',
        'conseil_etablissement',
        'conseil_professeurs',
        'conseil_discipline',
        'conseils_enseignement',
        'accueil_installation_eleves',
    ];

    private const DIFFICULTY_DOMAINS = [
        'pedagogique',
        'ressources_humaines',
        'financier',
        'matieres_oeuvre',
        'infrastructures_equipements',
    ];

    private const PRIMARY_LEVELS = ['CP1', 'CP2', 'CE1', 'CE2', 'CM1', 'CM2'];

    private const SECONDARY_LEVELS = ['6e', '5e', '4e', '3e', '2nde', '1ere', 'tle', 'bac_pro'];

    private const SCHOOL_DAYS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];

    private const SECONDARY_SCHOOL_PERIODS = [
        '7h-8h', '8h-9h', '9h-10h', '10h-11h', '11h-12h', '15h-16h', '16h-17h', '17h-18h',
    ];

    private const SECONDARY_GOVERNANCE_INSTANCES = [
        'Conseil de gestion',
        'Conseil de direction',
        "Conseil d'etablissement",
        'Conseil des prof.',
        'Conseil de discipline',
        "Conseils d'enseignement",
        'Conseils de classe',
        'Commission RCE',
    ];

    private const SECONDARY_STATUTORY_BODIES = [
        'Conseil de gestion',
        'Conseil de discipline',
        'Commission de recrutement',
        'Bureau du comite des eleves',
        "Bureau du Conseil de l'ecole",
    ];

    private const TEACHER_STATUSES = [
        'fonctionnaire', 'contractuel_etablissement', 'stagiaire', 'snd', 'vacataire', 'permanent', 'cooperant', 'autres',
    ];

    private const PRIMARY_SCHOOL_PERIODS = [
        '7h-8h', '8h-9h', '9h-10h', '10h-11h', '11h-12h', '14h-15h', '15h-16h', '16h-17h30',
    ];

    /**
     * @return array<int, string>
     */
    public static function keysForType(
        AnnualReportType $reportType,
        ?EtablissementType $etablissementType = null,
        ?string $etablissementStatus = null,
    ): array {
        $keys = $etablissementType === EtablissementType::Primaire
            ? [
                'identification', 'localisation', 'informations_generales', 'partenariats',
                'organisation_etablissement', 'effectifs_eleves', 'personnel_enseignant',
                'effectifs_edi',
                'personnel_direction', 'personnel_administration', 'personnels_appui_soutien',
                'preparation_rentree', 'deroulement_rentree', 'organes_gestion',
                'organisation_pedagogique', 'difficultes_solutions',
            ]
            : AnnualReportSections::KEYS;

        if ($reportType === AnnualReportType::Sortie) {
            $keys[] = 'resultats_examens';
        }

        if ($etablissementType !== null) {
            if ($etablissementStatus === 'public') {
                if (! in_array('situation_financiere', $keys, true)) {
                    $keys[] = 'situation_financiere';
                }
            } else {
                $keys = array_values(array_diff($keys, ['situation_financiere']));
            }
        }

        return $keys;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function draftValidationRules(
        AnnualReportType $reportType,
        ?EtablissementType $etablissementType = null,
        ?string $etablissementStatus = null,
    ): array {
        if ($etablissementType === EtablissementType::Primaire) {
            $rules = [
                'data.identification' => ['sometimes', 'array:administrative_code,opening_act_reference'],
                'data.identification.administrative_code' => ['sometimes', 'string', 'max:50'],
                'data.identification.opening_act_reference' => ['sometimes', 'nullable', 'string', 'max:500'],
                'data.localisation' => [
                    'sometimes', 'array:region,province,commune,arrondissement,secteur,village,distance_to_authority_km,postal_box,street,telephone,email,website,head_of_establishment,head_whatsapp,founder_name,founder_whatsapp',
                ],
                'data.localisation.region' => ['sometimes', 'nullable', 'string', 'max:150'],
                'data.localisation.province' => ['sometimes', 'nullable', 'string', 'max:150'],
                'data.localisation.commune' => ['sometimes', 'nullable', 'string', 'max:150'],
                'data.localisation.arrondissement' => ['sometimes', 'nullable', 'string', 'max:150'],
                'data.localisation.secteur' => ['sometimes', 'nullable', 'string', 'max:150'],
                'data.localisation.village' => ['sometimes', 'nullable', 'string', 'max:150'],
                'data.localisation.distance_to_authority_km' => ['sometimes', 'nullable', 'numeric', 'min:0'],
                'data.localisation.postal_box' => ['sometimes', 'nullable', 'string', 'max:50'],
                'data.localisation.street' => ['sometimes', 'nullable', 'string', 'max:200'],
                'data.localisation.telephone' => ['sometimes', 'nullable', 'string', 'max:30'],
                'data.localisation.email' => ['sometimes', 'nullable', 'email', 'max:255'],
                'data.localisation.website' => ['sometimes', 'nullable', 'url', 'max:255'],
                'data.localisation.head_of_establishment' => ['sometimes', 'nullable', 'string', 'max:200'],
                'data.localisation.head_whatsapp' => ['sometimes', 'nullable', 'string', 'max:30'],
                'data.localisation.founder_name' => ['sometimes', 'nullable', 'string', 'max:200'],
                'data.localisation.founder_whatsapp' => ['sometimes', 'nullable', 'string', 'max:30'],
                'data.informations_generales' => ['sometimes', 'array:polyvalent,conventionne,types_enseignement'],
                'data.informations_generales.polyvalent' => ['sometimes', 'boolean'],
                'data.informations_generales.conventionne' => ['sometimes', 'boolean'],
                'data.informations_generales.types_enseignement' => ['sometimes', 'array'],
                'data.informations_generales.types_enseignement.*' => [
                    'sometimes', Rule::in(['laic', 'franco_arabe', 'catholique', 'protestant', 'islamique']), 'distinct',
                ],
                'data.effectifs_eleves' => ['sometimes', 'array:niveaux,infrastructures'],
                'data.effectifs_eleves.niveaux' => ['sometimes', 'array'],
                'data.effectifs_eleves.niveaux.*' => [
                    'sometimes', 'array:niveau,classes_pedagogiques,filles,garcons,salles_classe',
                ],
                'data.effectifs_eleves.niveaux.*.niveau' => [
                    'sometimes', 'string', Rule::in(self::PRIMARY_LEVELS), 'distinct',
                ],
                'data.effectifs_eleves.niveaux.*.classes_pedagogiques' => ['sometimes', 'integer', 'min:0'],
                'data.effectifs_eleves.niveaux.*.filles' => ['sometimes', 'integer', 'min:0'],
                'data.effectifs_eleves.niveaux.*.garcons' => ['sometimes', 'integer', 'min:0'],
                'data.effectifs_eleves.niveaux.*.salles_classe' => ['sometimes', 'integer', 'min:0'],
                'data.effectifs_eleves.infrastructures' => ['sometimes', 'array:batiments'],
                'data.effectifs_eleves.infrastructures.batiments' => ['sometimes', 'integer', 'min:0'],
                'data.effectifs_edi' => ['sometimes', 'array:niveaux'],
                'data.effectifs_edi.niveaux' => ['sometimes', 'array'],
                'data.effectifs_edi.niveaux.*' => ['sometimes', 'array:niveau,filles,garcons'],
                'data.effectifs_edi.niveaux.*.niveau' => [
                    'sometimes', 'string', Rule::in(self::PRIMARY_LEVELS), 'distinct',
                ],
                'data.effectifs_edi.niveaux.*.filles' => ['sometimes', 'integer', 'min:0'],
                'data.effectifs_edi.niveaux.*.garcons' => ['sometimes', 'integer', 'min:0'],
                'data.personnel_enseignant' => ['sometimes', 'array:effectif_total,par_niveau'],
                'data.personnel_enseignant.effectif_total' => ['sometimes', 'array:enseignantes,enseignants'],
                'data.personnel_enseignant.effectif_total.enseignantes' => ['sometimes', 'integer', 'min:0'],
                'data.personnel_enseignant.effectif_total.enseignants' => ['sometimes', 'integer', 'min:0'],
                'data.personnel_enseignant.par_niveau' => ['sometimes', 'array'],
                'data.personnel_enseignant.par_niveau.*' => ['sometimes', 'array:niveau,enseignantes,enseignants'],
                'data.personnel_enseignant.par_niveau.*.niveau' => [
                    'sometimes', 'string', Rule::in(self::PRIMARY_LEVELS), 'distinct',
                ],
                'data.personnel_enseignant.par_niveau.*.enseignantes' => ['sometimes', 'integer', 'min:0'],
                'data.personnel_enseignant.par_niveau.*.enseignants' => ['sometimes', 'integer', 'min:0'],
                'data.personnel_direction' => ['sometimes', 'array:directeur'],
                'data.personnel_direction.directeur' => [
                    'sometimes', 'array:nom_complet,sexe,qualification,assure_classe',
                ],
                'data.personnel_direction.directeur.nom_complet' => ['sometimes', 'string', 'max:200'],
                'data.personnel_direction.directeur.sexe' => ['sometimes', Rule::in(['femme', 'homme'])],
                'data.personnel_direction.directeur.qualification' => ['sometimes', 'string', 'max:150'],
                'data.personnel_direction.directeur.assure_classe' => ['sometimes', 'boolean'],
                'data.partenariats' => ['sometimes', 'array', 'max:100'],
                'data.partenariats.*' => [
                    'sometimes', 'array:type,denomination,domaines_action,date_mise_en_oeuvre,responsable,contact',
                ],
                'data.partenariats.*.type' => ['sometimes', 'string', 'max:100'],
                'data.partenariats.*.denomination' => ['sometimes', 'string', 'max:200'],
                'data.partenariats.*.domaines_action' => ['sometimes', 'string', 'max:500'],
                'data.partenariats.*.date_mise_en_oeuvre' => ['sometimes', 'string', 'max:100'],
                'data.partenariats.*.responsable' => ['sometimes', 'string', 'max:200'],
                'data.partenariats.*.contact' => ['sometimes', 'string', 'max:100'],
                'data.organisation_etablissement' => [
                    'sometimes', 'array:devise,charte,reglement_interieur_specifique,projet_etablissement',
                ],
                'data.organisation_etablissement.devise' => ['sometimes', 'array:existe,texte'],
                'data.organisation_etablissement.devise.existe' => ['sometimes', 'boolean'],
                'data.organisation_etablissement.devise.texte' => ['sometimes', 'nullable', 'string', 'max:255'],
                'data.organisation_etablissement.charte' => ['sometimes', 'boolean'],
                'data.organisation_etablissement.reglement_interieur_specifique' => ['sometimes', 'boolean'],
                'data.organisation_etablissement.projet_etablissement' => ['sometimes', 'boolean'],
                'data.personnel_administration' => ['sometimes', 'array:personnels'],
                'data.personnel_administration.personnels' => ['sometimes', 'array', 'max:50'],
                'data.personnel_administration.personnels.*' => [
                    'sometimes', 'array:fonction,femmes,hommes',
                ],
                'data.personnel_administration.personnels.*.fonction' => [
                    'sometimes', 'string', 'max:120', 'distinct',
                ],
                'data.personnel_administration.personnels.*.femmes' => ['sometimes', 'integer', 'min:0'],
                'data.personnel_administration.personnels.*.hommes' => ['sometimes', 'integer', 'min:0'],
                'data.personnels_appui_soutien' => ['sometimes', 'array:fonctions,autres'],
                'data.personnels_appui_soutien.fonctions' => ['sometimes', 'array'],
                'data.personnels_appui_soutien.fonctions.*' => [
                    'sometimes', 'array:fonction,femmes,hommes', 'distinct:fonction',
                ],
                'data.personnels_appui_soutien.fonctions.*.fonction' => [
                    'sometimes', 'string', Rule::in(self::SUPPORT_STAFF_JOBS), 'distinct',
                ],
                'data.personnels_appui_soutien.fonctions.*.femmes' => ['sometimes', 'integer', 'min:0'],
                'data.personnels_appui_soutien.fonctions.*.hommes' => ['sometimes', 'integer', 'min:0'],
                'data.personnels_appui_soutien.autres' => ['sometimes', 'array'],
                'data.personnels_appui_soutien.autres.*' => ['sometimes', 'array:designation,femmes,hommes'],
                'data.personnels_appui_soutien.autres.*.designation' => ['sometimes', 'string', 'max:120'],
                'data.personnels_appui_soutien.autres.*.femmes' => ['sometimes', 'integer', 'min:0'],
                'data.personnels_appui_soutien.autres.*.hommes' => ['sometimes', 'integer', 'min:0'],
                ...self::managementBodyDraftRules(),
                'data.organisation_pedagogique' => ['sometimes', 'array:emplois_du_temps'],
                'data.organisation_pedagogique.emplois_du_temps' => ['sometimes', 'array', 'max:100'],
                'data.organisation_pedagogique.emplois_du_temps.*' => [
                    'sometimes', 'array:niveau,classe,grille,heures_dues,heures_assurees,enseignants_par_matiere',
                ],
                'data.organisation_pedagogique.emplois_du_temps.*.niveau' => [
                    'sometimes', 'string', Rule::in(self::PRIMARY_LEVELS),
                ],
                'data.organisation_pedagogique.emplois_du_temps.*.classe' => ['sometimes', 'string', 'max:100'],
                'data.organisation_pedagogique.emplois_du_temps.*.grille' => [
                    'sometimes', 'array:'.implode(',', self::SCHOOL_DAYS),
                ],
                'data.organisation_pedagogique.emplois_du_temps.*.heures_dues' => [
                    'sometimes', 'integer', 'min:0', 'max:60',
                ],
                'data.organisation_pedagogique.emplois_du_temps.*.heures_assurees' => [
                    'sometimes', 'integer', 'min:0', 'max:60',
                ],
                'data.organisation_pedagogique.emplois_du_temps.*.enseignants_par_matiere' => ['sometimes', 'array', 'max:50'],
                'data.organisation_pedagogique.emplois_du_temps.*.enseignants_par_matiere.*' => ['sometimes', 'array:matiere,enseignant'],
                'data.organisation_pedagogique.emplois_du_temps.*.enseignants_par_matiere.*.matiere' => ['sometimes', 'string', 'max:120'],
                'data.organisation_pedagogique.emplois_du_temps.*.enseignants_par_matiere.*.enseignant' => ['sometimes', 'string', 'max:200'],
                'data.difficultes_solutions' => ['sometimes', 'array:domaines,autres'],
                'data.difficultes_solutions.domaines' => [
                    'sometimes', 'array:'.implode(',', self::DIFFICULTY_DOMAINS),
                ],
                'data.difficultes_solutions.autres' => ['sometimes', 'array', 'max:50'],
                'data.difficultes_solutions.autres.*' => [
                    'sometimes', 'array:domaine,difficultes,solutions_envisagees',
                ],
                'data.difficultes_solutions.autres.*.domaine' => ['sometimes', 'string', 'max:200'],
                'data.difficultes_solutions.autres.*.difficultes' => [
                    'sometimes', 'nullable', 'string', 'max:5000',
                ],
                'data.difficultes_solutions.autres.*.solutions_envisagees' => [
                    'sometimes', 'nullable', 'string', 'max:5000',
                ],
            ];

            foreach (self::SCHOOL_DAYS as $day) {
                $dayPath = "data.organisation_pedagogique.emplois_du_temps.*.grille.$day";
                $rules[$dayPath] = ['sometimes', 'array:'.implode(',', self::PRIMARY_SCHOOL_PERIODS)];

                foreach (self::PRIMARY_SCHOOL_PERIODS as $period) {
                    $rules["$dayPath.$period"] = ['sometimes', 'nullable', 'string', 'max:120'];
                }
            }

            foreach (self::DIFFICULTY_DOMAINS as $domain) {
                $domainPath = "data.difficultes_solutions.domaines.$domain";
                $rules[$domainPath] = ['sometimes', 'array:difficultes,solutions_envisagees'];
                $rules["$domainPath.difficultes"] = ['sometimes', 'nullable', 'string', 'max:5000'];
                $rules["$domainPath.solutions_envisagees"] = [
                    'sometimes', 'nullable', 'string', 'max:5000',
                ];
            }

            if ($etablissementStatus === 'public') {
                $rules += self::financialRules();
            }

            foreach ([
                'preparation_rentree' => self::PREPARATION_ACTIVITIES,
                'deroulement_rentree' => self::START_OF_YEAR_ACTIVITIES,
            ] as $section => $activityKeys) {
                $sectionPath = "data.$section";
                $sectionKeys = $section === 'deroulement_rentree'
                    ? 'activites,autres,date_debut_effectif_cours'
                    : 'activites,autres';
                $rules[$sectionPath] = ['sometimes', "array:$sectionKeys"];
                if ($section === 'deroulement_rentree') {
                    $rules["$sectionPath.date_debut_effectif_cours"] = [
                        'sometimes', 'nullable', 'date_format:Y-m-d',
                    ];
                }
                $rules["$sectionPath.activites"] = ['sometimes', 'array:'.implode(',', $activityKeys)];
                $rules["$sectionPath.autres"] = ['sometimes', 'array', 'max:50'];
                $rules["$sectionPath.autres.*"] = ['sometimes', 'array:activite,realisee,date_periode,observations'];
                $rules["$sectionPath.autres.*.activite"] = ['sometimes', 'string', 'max:200'];
                $rules["$sectionPath.autres.*.realisee"] = ['sometimes', 'boolean'];
                $rules["$sectionPath.autres.*.date_periode"] = ['sometimes', 'nullable', 'string', 'max:100'];
                $rules["$sectionPath.autres.*.observations"] = ['sometimes', 'nullable', 'string', 'max:1000'];

                foreach ($activityKeys as $activityKey) {
                    $activityPath = "$sectionPath.activites.$activityKey";
                    $rules[$activityPath] = ['sometimes', 'array:realisee,date_periode,observations'];
                    $rules["$activityPath.realisee"] = ['sometimes', 'boolean'];
                    $rules["$activityPath.date_periode"] = ['sometimes', 'nullable', 'string', 'max:100'];
                    $rules["$activityPath.observations"] = ['sometimes', 'nullable', 'string', 'max:1000'];
                }
            }

            if ($reportType === AnnualReportType::Sortie) {
                $rules += [
                    'data.resultats_examens' => ['sometimes', 'array:examens'],
                    'data.resultats_examens.examens' => ['sometimes', 'array'],
                    'data.resultats_examens.examens.*' => ['sometimes', 'array:examen,presentes,admis'],
                    'data.resultats_examens.examens.*.examen' => [
                        'sometimes', 'string', 'in:CEP', 'distinct:ignore_case',
                    ],
                    'data.resultats_examens.examens.*.presentes' => ['sometimes', 'array:filles,garcons'],
                    'data.resultats_examens.examens.*.presentes.filles' => ['sometimes', 'integer', 'min:0'],
                    'data.resultats_examens.examens.*.presentes.garcons' => ['sometimes', 'integer', 'min:0'],
                    'data.resultats_examens.examens.*.admis' => ['sometimes', 'array:filles,garcons'],
                    'data.resultats_examens.examens.*.admis.filles' => ['sometimes', 'integer', 'min:0'],
                    'data.resultats_examens.examens.*.admis.garcons' => ['sometimes', 'integer', 'min:0'],
                ];
            }

            return $rules;
        }

        if ($etablissementType !== EtablissementType::Secondaire) {
            return [];
        }

        $rules = [
            'data.identification' => ['sometimes', 'array:administrative_code,opening_act_reference'],
            'data.identification.administrative_code' => ['sometimes', 'string', 'max:50'],
            'data.identification.opening_act_reference' => ['sometimes', 'nullable', 'string', 'max:500'],
            'data.localisation' => [
                'sometimes', 'array:region,province,commune,arrondissement,secteur,village,distance_to_authority_km,postal_box,street,telephone,email,website,head_of_establishment,head_whatsapp,founder_name,founder_whatsapp',
            ],
            'data.localisation.region' => ['sometimes', 'nullable', 'string', 'max:150'],
            'data.localisation.province' => ['sometimes', 'nullable', 'string', 'max:150'],
            'data.localisation.commune' => ['sometimes', 'nullable', 'string', 'max:150'],
            'data.localisation.arrondissement' => ['sometimes', 'nullable', 'string', 'max:150'],
            'data.localisation.secteur' => ['sometimes', 'nullable', 'string', 'max:150'],
            'data.localisation.village' => ['sometimes', 'nullable', 'string', 'max:150'],
            'data.localisation.distance_to_authority_km' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'data.localisation.postal_box' => ['sometimes', 'nullable', 'string', 'max:50'],
            'data.localisation.street' => ['sometimes', 'nullable', 'string', 'max:200'],
            'data.localisation.telephone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'data.localisation.email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'data.localisation.website' => ['sometimes', 'nullable', 'url', 'max:255'],
            'data.localisation.head_of_establishment' => ['sometimes', 'nullable', 'string', 'max:200'],
            'data.localisation.head_whatsapp' => ['sometimes', 'nullable', 'string', 'max:30'],
            'data.localisation.founder_name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'data.localisation.founder_whatsapp' => ['sometimes', 'nullable', 'string', 'max:30'],
            'data.informations_generales' => ['sometimes', 'array:types_enseignement'],
            'data.informations_generales.types_enseignement' => ['sometimes', 'array', 'list', 'max:5'],
            'data.informations_generales.types_enseignement.*' => [
                'sometimes', 'array:'.($etablissementStatus === 'public' ? 'type,polyvalent' : 'type,polyvalent,conventionne'),
            ],
            'data.informations_generales.types_enseignement.*.type' => [
                'sometimes', 'string', Rule::in(['laic', 'franco_arabe', 'catholique', 'protestant', 'islamique']), 'distinct',
            ],
            'data.informations_generales.types_enseignement.*.polyvalent' => ['sometimes', 'boolean'],
            'data.effectifs_eleves' => ['sometimes', 'array:post_primaire,secondaire,infrastructures'],
            'data.effectifs_eleves.post_primaire' => ['sometimes', 'array'],
            'data.effectifs_eleves.post_primaire.*' => ['sometimes', 'array:niveau,nombre_classes,filles,garcons'],
            'data.effectifs_eleves.post_primaire.*.niveau' => ['sometimes', 'string', 'in:6e,5e,4e,3e'],
            'data.effectifs_eleves.post_primaire.*.nombre_classes' => ['sometimes', 'integer', 'min:0'],
            'data.effectifs_eleves.post_primaire.*.filles' => ['sometimes', 'integer', 'min:0'],
            'data.effectifs_eleves.post_primaire.*.garcons' => ['sometimes', 'integer', 'min:0'],
            'data.effectifs_eleves.secondaire' => ['sometimes', 'array'],
            'data.effectifs_eleves.secondaire.*' => ['sometimes', 'array:niveau,serie,nombre_classes,filles,garcons'],
            'data.effectifs_eleves.secondaire.*.niveau' => ['sometimes', 'string', 'in:2nde,1ere,bac_pro,tle'],
            'data.effectifs_eleves.secondaire.*.serie' => [
                'sometimes', 'string', 'in:A,A_prime,C,C_prime,D,D_prime,1,2',
            ],
            'data.effectifs_eleves.secondaire.*.nombre_classes' => ['sometimes', 'integer', 'min:0'],
            'data.effectifs_eleves.secondaire.*.filles' => ['sometimes', 'integer', 'min:0'],
            'data.effectifs_eleves.secondaire.*.garcons' => ['sometimes', 'integer', 'min:0'],
            'data.effectifs_eleves.infrastructures' => [
                'sometimes', 'array:salles_abri_precaire,salles_emprunt,salles_non_utilisees',
            ],
            'data.effectifs_eleves.infrastructures.salles_abri_precaire' => ['sometimes', 'integer', 'min:0'],
            'data.effectifs_eleves.infrastructures.salles_emprunt' => ['sometimes', 'integer', 'min:0'],
            'data.effectifs_eleves.infrastructures.salles_non_utilisees' => ['sometimes', 'integer', 'min:0'],
            'data.organisation_pedagogique' => ['sometimes', 'array:emplois_du_temps'],
            'data.organisation_pedagogique.emplois_du_temps' => ['sometimes', 'array', 'list', 'max:100'],
            'data.organisation_pedagogique.emplois_du_temps.*' => [
                'sometimes', 'array:niveau,serie,classe,grille',
            ],
            'data.organisation_pedagogique.emplois_du_temps.*.niveau' => [
                'sometimes', 'string', Rule::in(self::SECONDARY_LEVELS),
            ],
            'data.organisation_pedagogique.emplois_du_temps.*.serie' => [
                'sometimes', 'string', 'in:A,A_prime,C,C_prime,D,D_prime,1,2',
            ],
            'data.organisation_pedagogique.emplois_du_temps.*.classe' => ['sometimes', 'string', 'max:100'],
            'data.organisation_pedagogique.emplois_du_temps.*.grille' => [
                'sometimes', 'array:'.implode(',', self::SCHOOL_DAYS),
            ],
            'data.fiches_professeurs' => ['sometimes', 'array:professeurs'],
            'data.fiches_professeurs.professeurs' => ['sometimes', 'array', 'list', 'max:500'],
            'data.fiches_professeurs.professeurs.*' => [
                'sometimes', 'array:nom_complet,matricule,contact,date_naissance,lieu_naissance,sexe,disciplines_enseignees,titre_capacite,diplome_plus_eleve,date_prise_service_etablissement,date_entree_fonction_publique,reference_autorisation_enseigner,statut,second_etablissement,emploi_du_temps',
            ],
            'data.fiches_professeurs.professeurs.*.nom_complet' => ['sometimes', 'string', 'max:200'],
            'data.fiches_professeurs.professeurs.*.matricule' => ['sometimes', 'nullable', 'string', 'max:100'],
            'data.fiches_professeurs.professeurs.*.contact' => ['sometimes', 'nullable', 'string', 'max:100'],
            'data.fiches_professeurs.professeurs.*.date_naissance' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'data.fiches_professeurs.professeurs.*.lieu_naissance' => ['sometimes', 'nullable', 'string', 'max:200'],
            'data.fiches_professeurs.professeurs.*.sexe' => ['sometimes', Rule::in(['femme', 'homme'])],
            'data.fiches_professeurs.professeurs.*.disciplines_enseignees' => ['sometimes', 'array', 'list', 'max:30'],
            'data.fiches_professeurs.professeurs.*.disciplines_enseignees.*' => ['sometimes', 'string', 'max:120'],
            'data.fiches_professeurs.professeurs.*.titre_capacite' => ['sometimes', 'nullable', 'string', 'max:200'],
            'data.fiches_professeurs.professeurs.*.diplome_plus_eleve' => ['sometimes', 'nullable', 'string', 'max:200'],
            'data.fiches_professeurs.professeurs.*.date_prise_service_etablissement' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'data.fiches_professeurs.professeurs.*.date_entree_fonction_publique' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'data.fiches_professeurs.professeurs.*.reference_autorisation_enseigner' => ['sometimes', 'nullable', 'string', 'max:200'],
            'data.fiches_professeurs.professeurs.*.statut' => ['sometimes', Rule::in(self::TEACHER_STATUSES)],
            'data.fiches_professeurs.professeurs.*.second_etablissement' => ['sometimes', 'nullable', 'string', 'max:200'],
            'data.fiches_professeurs.professeurs.*.emploi_du_temps' => ['sometimes', 'array:grille,heures_dues,heures_assurees'],
            'data.fiches_professeurs.professeurs.*.emploi_du_temps.grille' => [
                'sometimes', 'array:'.implode(',', self::SCHOOL_DAYS),
            ],
            'data.fiches_professeurs.professeurs.*.emploi_du_temps.heures_dues' => ['sometimes', 'integer', 'min:0', 'max:60'],
            'data.fiches_professeurs.professeurs.*.emploi_du_temps.heures_assurees' => ['sometimes', 'integer', 'min:0', 'max:60'],
            'data.professeurs_principaux' => ['sometimes', 'array:professeurs'],
            'data.professeurs_principaux.professeurs' => ['sometimes', 'array', 'list', 'max:100'],
            'data.professeurs_principaux.professeurs.*' => ['sometimes', 'array:classe,nom_complet'],
            'data.professeurs_principaux.professeurs.*.classe' => ['sometimes', 'string', 'max:100'],
            'data.professeurs_principaux.professeurs.*.nom_complet' => ['sometimes', 'string', 'max:200'],
            'data.matieres_specifiques' => ['sometimes', 'array:matieres'],
            'data.matieres_specifiques.matieres' => ['sometimes', 'array', 'list', 'max:100'],
            'data.matieres_specifiques.matieres.*' => ['sometimes', 'string', 'max:150'],
            'data.cours_soir' => [
                'sometimes', 'array:existe,annee_ouverture,reference,organisateur,autre_organisateur,denomination,directeur_nom_complet,directeur_contact,effectifs',
            ],
            'data.cours_soir.existe' => ['sometimes', 'boolean'],
            'data.cours_soir.annee_ouverture' => ['sometimes', 'nullable', 'integer', 'min:1900', 'max:2100'],
            'data.cours_soir.reference' => ['sometimes', 'nullable', 'string', 'max:200'],
            'data.cours_soir.organisateur' => ['sometimes', Rule::in(['syndicat', 'association', 'fondateur', 'autres'])],
            'data.cours_soir.autre_organisateur' => ['sometimes', 'nullable', 'string', 'max:200'],
            'data.cours_soir.denomination' => ['sometimes', 'nullable', 'string', 'max:200'],
            'data.cours_soir.directeur_nom_complet' => ['sometimes', 'nullable', 'string', 'max:200'],
            'data.cours_soir.directeur_contact' => ['sometimes', 'nullable', 'string', 'max:100'],
            'data.cours_soir.effectifs' => ['sometimes', 'array', 'list', 'max:100'],
            'data.cours_soir.effectifs.*' => ['sometimes', 'array:niveau,serie,nombre_classes,filles,garcons'],
            'data.cours_soir.effectifs.*.niveau' => ['sometimes', 'string', Rule::in(self::SECONDARY_LEVELS)],
            'data.cours_soir.effectifs.*.serie' => ['sometimes', 'nullable', 'string', 'in:A,A_prime,C,C_prime,D,D_prime,1,2'],
            'data.cours_soir.effectifs.*.nombre_classes' => ['sometimes', 'integer', 'min:0'],
            'data.cours_soir.effectifs.*.filles' => ['sometimes', 'integer', 'min:0'],
            'data.cours_soir.effectifs.*.garcons' => ['sometimes', 'integer', 'min:0'],
            'data.effectifs_edi' => ['sometimes', 'array:post_primaire,secondaire'],
            'data.effectifs_edi.post_primaire' => ['sometimes', 'array'],
            'data.effectifs_edi.post_primaire.*' => ['sometimes', 'array:niveau,filles,garcons'],
            'data.effectifs_edi.post_primaire.*.niveau' => ['sometimes', 'string', 'in:6e,5e,4e,3e'],
            'data.effectifs_edi.post_primaire.*.filles' => ['sometimes', 'integer', 'min:0'],
            'data.effectifs_edi.post_primaire.*.garcons' => ['sometimes', 'integer', 'min:0'],
            'data.effectifs_edi.secondaire' => ['sometimes', 'array'],
            'data.effectifs_edi.secondaire.*' => ['sometimes', 'array:niveau,serie,filles,garcons'],
            'data.effectifs_edi.secondaire.*.niveau' => ['sometimes', 'string', 'in:2nde,1ere,bac_pro,tle'],
            'data.effectifs_edi.secondaire.*.serie' => [
                'sometimes', 'string', 'in:A,A_prime,C,C_prime,D,D_prime,1,2',
            ],
            'data.effectifs_edi.secondaire.*.filles' => ['sometimes', 'integer', 'min:0'],
            'data.effectifs_edi.secondaire.*.garcons' => ['sometimes', 'integer', 'min:0'],
            'data.resultats_concours' => ['sometimes', 'array:concours'],
            'data.resultats_concours.concours' => ['sometimes', 'array'],
            'data.resultats_concours.concours.*' => ['sometimes', 'array:concours,inscrits,presents,admis'],
            'data.resultats_concours.concours.*.concours' => [
                'sometimes', 'string', 'in:entree_2nde,entree_1ere_bep,entree_1ere_bac_pro',
            ],
            'data.resultats_concours.concours.*.inscrits' => ['sometimes', 'array:filles,garcons'],
            'data.resultats_concours.concours.*.inscrits.filles' => ['sometimes', 'integer', 'min:0'],
            'data.resultats_concours.concours.*.inscrits.garcons' => ['sometimes', 'integer', 'min:0'],
            'data.resultats_concours.concours.*.presents' => ['sometimes', 'array:filles,garcons'],
            'data.resultats_concours.concours.*.presents.filles' => ['sometimes', 'integer', 'min:0'],
            'data.resultats_concours.concours.*.presents.garcons' => ['sometimes', 'integer', 'min:0'],
            'data.resultats_concours.concours.*.admis' => ['sometimes', 'array:filles,garcons'],
            'data.resultats_concours.concours.*.admis.filles' => ['sometimes', 'integer', 'min:0'],
            'data.resultats_concours.concours.*.admis.garcons' => ['sometimes', 'integer', 'min:0'],
            'data.personnel_enseignant' => ['sometimes', 'array:public,prive'],
            'data.personnel_enseignant.*' => ['sometimes', 'array'],
            'data.personnel_enseignant.*.*' => [
                'sometimes', 'array:discipline,permanents,non_permanents,vacataires,postes_a_pourvoir',
            ],
            'data.personnel_enseignant.*.*.discipline' => ['sometimes', 'string', 'max:100'],
            'data.personnel_enseignant.*.*.permanents' => ['sometimes', 'array:femmes,hommes'],
            'data.personnel_enseignant.*.*.permanents.femmes' => ['sometimes', 'integer', 'min:0'],
            'data.personnel_enseignant.*.*.permanents.hommes' => ['sometimes', 'integer', 'min:0'],
            'data.personnel_enseignant.*.*.non_permanents' => ['sometimes', 'array:femmes,hommes'],
            'data.personnel_enseignant.*.*.non_permanents.femmes' => ['sometimes', 'integer', 'min:0'],
            'data.personnel_enseignant.*.*.non_permanents.hommes' => ['sometimes', 'integer', 'min:0'],
            'data.personnel_enseignant.*.*.vacataires' => ['sometimes', 'array:femmes,hommes'],
            'data.personnel_enseignant.*.*.vacataires.femmes' => ['sometimes', 'integer', 'min:0'],
            'data.personnel_enseignant.*.*.vacataires.hommes' => ['sometimes', 'integer', 'min:0'],
            'data.personnel_enseignant.*.*.postes_a_pourvoir' => ['sometimes', 'integer', 'min:0'],
            'data.personnel_direction' => ['sometimes', 'array:public,prive'],
            'data.personnel_direction.*' => ['sometimes', 'array'],
            'data.personnel_direction.*.*' => [
                'sometimes', 'array:fonction,nom_complet,sexe,titre_capacite,disciplines_enseignees,observations',
            ],
            'data.personnel_direction.*.*.fonction' => ['sometimes', 'string', 'max:100'],
            'data.personnel_direction.*.*.nom_complet' => ['sometimes', 'string', 'max:200'],
            'data.personnel_direction.*.*.sexe' => ['sometimes', Rule::in(['femme', 'homme'])],
            'data.personnel_direction.*.*.titre_capacite' => ['sometimes', 'string', 'max:150'],
            'data.personnel_direction.*.*.disciplines_enseignees' => ['sometimes', 'array'],
            'data.personnel_direction.*.*.disciplines_enseignees.*' => ['sometimes', 'string', 'max:100'],
            'data.personnel_direction.*.*.observations' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];

        if ($etablissementStatus !== 'public') {
            $rules['data.informations_generales.types_enseignement.*.conventionne'] = ['sometimes', 'boolean'];
        }

        $rules += self::managementBodyDraftRules(withSecondaryStructures: true);
        $rules += self::stateAssignmentDraftRules($etablissementStatus);

        $administrationStatusesByCategory = [
            'public' => self::PUBLIC_ADMINISTRATION_STATUSES,
            'prive' => self::PRIVATE_ADMINISTRATION_STATUSES,
        ];

        $rules['data.personnel_administration'] = ['sometimes', 'array:public,prive'];

        foreach ($administrationStatusesByCategory as $category => $statuses) {
            $categoryPath = "data.personnel_administration.$category";
            $rules[$categoryPath] = ['sometimes', 'array'];
            $rules[$categoryPath.'.*'] = [
                'sometimes',
                'array:'.implode(',', ['fonction', ...$statuses, 'postes_a_pourvoir']),
            ];
            $rules[$categoryPath.'.*.fonction'] = ['sometimes', 'string', 'max:100'];
            $rules[$categoryPath.'.*.postes_a_pourvoir'] = ['sometimes', 'integer', 'min:0'];

            foreach ($statuses as $status) {
                $rules["$categoryPath.*.$status"] = ['sometimes', 'array:femmes,hommes'];
                $rules["$categoryPath.*.$status.femmes"] = ['sometimes', 'integer', 'min:0'];
                $rules["$categoryPath.*.$status.hommes"] = ['sometimes', 'integer', 'min:0'];
            }
        }

        $rules['data.personnels_specifiques'] = ['sometimes', 'array:public,prive'];
        $rules['data.personnels_specifiques.*'] = [
            'sometimes',
            'array:'.implode(',', self::SPECIFIC_STAFF_CATEGORIES),
        ];
        $rules['data.personnels_specifiques.*.*'] = ['sometimes', 'array:femmes,hommes'];
        $rules['data.personnels_specifiques.*.*.femmes'] = ['sometimes', 'integer', 'min:0'];
        $rules['data.personnels_specifiques.*.*.hommes'] = ['sometimes', 'integer', 'min:0'];

        $rules['data.personnels_appui_soutien'] = ['sometimes', 'array:public,prive'];
        $rules['data.personnels_appui_soutien.*'] = [
            'sometimes',
            'array:'.implode(',', self::SUPPORT_STAFF_STATUSES),
        ];

        foreach (self::SUPPORT_STAFF_STATUSES as $status) {
            $statusPath = "data.personnels_appui_soutien.*.$status";
            $rules[$statusPath] = [
                'sometimes',
                'array:'.implode(',', [...self::SUPPORT_STAFF_JOBS, 'autres']),
            ];

            foreach (self::SUPPORT_STAFF_JOBS as $job) {
                $rules["$statusPath.$job"] = ['sometimes', 'array:femmes,hommes'];
                $rules["$statusPath.$job.femmes"] = ['sometimes', 'integer', 'min:0'];
                $rules["$statusPath.$job.hommes"] = ['sometimes', 'integer', 'min:0'];
            }

            $rules["$statusPath.autres"] = ['sometimes', 'array'];
            $rules["$statusPath.autres.*"] = ['sometimes', 'array:designation,femmes,hommes'];
            $rules["$statusPath.autres.*.designation"] = ['sometimes', 'string', 'max:100'];
            $rules["$statusPath.autres.*.femmes"] = ['sometimes', 'integer', 'min:0'];
            $rules["$statusPath.autres.*.hommes"] = ['sometimes', 'integer', 'min:0'];
        }

        $activitiesBySection = [
            'preparation_rentree' => self::PREPARATION_ACTIVITIES,
            'deroulement_rentree' => self::START_OF_YEAR_ACTIVITIES,
        ];

        foreach (self::SCHOOL_DAYS as $day) {
            $dayPath = "data.organisation_pedagogique.emplois_du_temps.*.grille.$day";
            $rules[$dayPath] = ['sometimes', 'array:'.implode(',', self::SECONDARY_SCHOOL_PERIODS)];

            foreach (self::SECONDARY_SCHOOL_PERIODS as $period) {
                $rules["$dayPath.$period"] = ['sometimes', 'nullable', 'string', 'max:120'];
            }

            $teacherDayPath = "data.fiches_professeurs.professeurs.*.emploi_du_temps.grille.$day";
            $rules[$teacherDayPath] = ['sometimes', 'array:'.implode(',', self::SECONDARY_SCHOOL_PERIODS)];

            foreach (self::SECONDARY_SCHOOL_PERIODS as $period) {
                $rules["$teacherDayPath.$period"] = ['sometimes', 'nullable', 'string', 'max:120'];
            }
        }

        foreach ($activitiesBySection as $section => $activityKeys) {
            $sectionPath = "data.$section";
            $rules[$sectionPath] = ['sometimes', 'array:activites,autres'];
            $rules["$sectionPath.activites"] = ['sometimes', 'array:'.implode(',', $activityKeys)];
            $rules["$sectionPath.autres"] = ['sometimes', 'array'];
            $rules["$sectionPath.autres.*"] = ['sometimes', 'array:activite,realisee,date_periode,observations'];
            $rules["$sectionPath.autres.*.activite"] = ['sometimes', 'string', 'max:200'];
            $rules["$sectionPath.autres.*.realisee"] = ['sometimes', 'boolean'];
            $rules["$sectionPath.autres.*.date_periode"] = ['sometimes', 'nullable', 'string', 'max:100'];
            $rules["$sectionPath.autres.*.observations"] = ['sometimes', 'nullable', 'string', 'max:1000'];

            foreach ($activityKeys as $activityKey) {
                $activityPath = "$sectionPath.activites.$activityKey";
                $rules[$activityPath] = ['sometimes', 'array:realisee,date_periode,observations'];
                $rules["$activityPath.realisee"] = ['sometimes', 'boolean'];
                $rules["$activityPath.date_periode"] = ['sometimes', 'nullable', 'string', 'max:100'];
                $rules["$activityPath.observations"] = ['sometimes', 'nullable', 'string', 'max:1000'];
            }
        }

        $rules['data.organisation_etablissement'] = [
            'sometimes',
            'array:devise,charte,reglement_interieur_specifique,projet_etablissement',
        ];
        $rules['data.organisation_etablissement.devise'] = ['sometimes', 'array:existe,texte'];
        $rules['data.organisation_etablissement.devise.existe'] = ['sometimes', 'boolean'];
        $rules['data.organisation_etablissement.devise.texte'] = ['sometimes', 'nullable', 'string', 'max:255'];
        $rules['data.organisation_etablissement.charte'] = ['sometimes', 'boolean'];
        $rules['data.organisation_etablissement.reglement_interieur_specifique'] = ['sometimes', 'boolean'];
        $rules['data.organisation_etablissement.projet_etablissement'] = ['sometimes', 'boolean'];
        $rules['data.partenariats'] = ['sometimes', 'array'];
        $rules['data.partenariats.*'] = [
            'sometimes',
            'array:type,denomination,domaines_action,date_mise_en_oeuvre,responsable,contact',
        ];
        $rules['data.partenariats.*.type'] = ['sometimes', 'string', 'max:100'];
        $rules['data.partenariats.*.denomination'] = ['sometimes', 'string', 'max:200'];
        $rules['data.partenariats.*.domaines_action'] = ['sometimes', 'string', 'max:500'];
        $rules['data.partenariats.*.date_mise_en_oeuvre'] = ['sometimes', 'string', 'max:100'];
        $rules['data.partenariats.*.responsable'] = ['sometimes', 'string', 'max:200'];
        $rules['data.partenariats.*.contact'] = ['sometimes', 'string', 'max:100'];
        $rules['data.difficultes_solutions'] = ['sometimes', 'array:domaines,autres'];
        $rules['data.difficultes_solutions.domaines'] = [
            'sometimes',
            'array:'.implode(',', self::DIFFICULTY_DOMAINS),
        ];
        $rules['data.difficultes_solutions.autres'] = ['sometimes', 'array'];
        $rules['data.difficultes_solutions.autres.*'] = [
            'sometimes',
            'array:domaine,difficultes,solutions_envisagees',
        ];
        $rules['data.difficultes_solutions.autres.*.domaine'] = ['sometimes', 'string', 'max:200'];
        $rules['data.difficultes_solutions.autres.*.difficultes'] = ['sometimes', 'nullable', 'string', 'max:5000'];
        $rules['data.difficultes_solutions.autres.*.solutions_envisagees'] = [
            'sometimes', 'nullable', 'string', 'max:5000',
        ];

        foreach (self::DIFFICULTY_DOMAINS as $domain) {
            $domainPath = "data.difficultes_solutions.domaines.$domain";
            $rules[$domainPath] = ['sometimes', 'array:difficultes,solutions_envisagees'];
            $rules["$domainPath.difficultes"] = ['sometimes', 'nullable', 'string', 'max:5000'];
            $rules["$domainPath.solutions_envisagees"] = ['sometimes', 'nullable', 'string', 'max:5000'];
        }

        $rules['data.eleves_metiers'] = ['sometimes', 'array:metiers'];
        $rules['data.eleves_metiers.metiers'] = ['sometimes', 'array'];
        $rules['data.eleves_metiers.metiers.*'] = ['sometimes', 'array:metier,filles,garcons'];
        $rules['data.eleves_metiers.metiers.*.metier'] = ['sometimes', 'string', 'max:150'];
        $rules['data.eleves_metiers.metiers.*.filles'] = ['sometimes', 'integer', 'min:0'];
        $rules['data.eleves_metiers.metiers.*.garcons'] = ['sometimes', 'integer', 'min:0'];

        if ($etablissementStatus === 'public') {
            $rules += self::financialRules();
        }

        if ($reportType !== AnnualReportType::Sortie) {
            return $rules;
        }

        return $rules + [
            'data.resultats_examens' => ['sometimes', 'array:examens'],
            'data.resultats_examens.examens' => ['sometimes', 'array'],
            'data.resultats_examens.examens.*' => ['sometimes', 'array:examen,presentes,admis'],
            'data.resultats_examens.examens.*.examen' => [
                'sometimes', 'string', 'max:80', 'distinct:ignore_case',
            ],
            'data.resultats_examens.examens.*.presentes' => ['sometimes', 'array:filles,garcons'],
            'data.resultats_examens.examens.*.presentes.filles' => ['sometimes', 'integer', 'min:0'],
            'data.resultats_examens.examens.*.presentes.garcons' => ['sometimes', 'integer', 'min:0'],
            'data.resultats_examens.examens.*.admis' => ['sometimes', 'array:filles,garcons'],
            'data.resultats_examens.examens.*.admis.filles' => ['sometimes', 'integer', 'min:0'],
            'data.resultats_examens.examens.*.admis.garcons' => ['sometimes', 'integer', 'min:0'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, string>
     */
    public static function missing(
        array $data,
        AnnualReportType $reportType = AnnualReportType::Rentree,
        ?EtablissementType $etablissementType = null,
        ?string $etablissementStatus = null,
    ): array {
        return array_values(array_diff(self::keysForType($reportType, $etablissementType, $etablissementStatus), array_keys($data)));
    }

    /**
     * Rejects EDI counts that exceed the matching total enrollment when both are present.
     *
     * @param  array<string, mixed>  $data
     */
    public static function validatePrimaryEdiCounts(array $data, Validator $validator): void
    {
        if ($validator->errors()->hasAny([
            'data.effectifs_eleves.niveaux',
            'data.effectifs_edi.niveaux',
        ])) {
            return;
        }

        $enrollmentByLevel = [];
        foreach ($data['effectifs_eleves']['niveaux'] ?? [] as $level) {
            if (is_array($level) && isset($level['niveau'])) {
                $enrollmentByLevel[$level['niveau']] = $level;
            }
        }

        foreach ($data['effectifs_edi']['niveaux'] ?? [] as $index => $ediLevel) {
            if (! is_array($ediLevel) || ! isset($enrollmentByLevel[$ediLevel['niveau'] ?? ''])) {
                continue;
            }

            foreach (['filles', 'garcons'] as $gender) {
                if (
                    array_key_exists($gender, $ediLevel)
                    && array_key_exists($gender, $enrollmentByLevel[$ediLevel['niveau']])
                    && $ediLevel[$gender] > $enrollmentByLevel[$ediLevel['niveau']][$gender]
                ) {
                    $validator->errors()->add(
                        "data.effectifs_edi.niveaux.$index.$gender",
                        'L’effectif EDI ne peut pas dépasser l’effectif total du même niveau.',
                    );
                }
            }
        }
    }

    /**
     * Rejects secondary EDI counts that exceed or do not match total enrollment rows.
     *
     * @param  array<string, mixed>  $data
     */
    public static function validateSecondaryEdiCounts(array $data, Validator $validator): void
    {
        $affectedPaths = [
            'data.effectifs_eleves.post_primaire',
            'data.effectifs_eleves.secondaire',
            'data.effectifs_edi.post_primaire',
            'data.effectifs_edi.secondaire',
        ];

        if ($validator->errors()->hasAny($affectedPaths)) {
            return;
        }

        $enrollmentData = $data['effectifs_eleves'] ?? null;
        $ediData = $data['effectifs_edi'] ?? null;
        if (! is_array($enrollmentData) || ! is_array($ediData)) {
            return;
        }

        foreach (['post_primaire', 'secondaire'] as $schoolLevelGroup) {
            $enrollmentByKey = [];
            foreach ($enrollmentData[$schoolLevelGroup] ?? [] as $enrollmentRow) {
                if (! is_array($enrollmentRow)) {
                    continue;
                }

                $key = self::secondaryEnrollmentKey($schoolLevelGroup, $enrollmentRow);
                if ($key !== null) {
                    $enrollmentByKey[$key] = $enrollmentRow;
                }
            }

            foreach ($ediData[$schoolLevelGroup] ?? [] as $index => $ediRow) {
                if (! is_array($ediRow)) {
                    continue;
                }

                $key = self::secondaryEnrollmentKey($schoolLevelGroup, $ediRow);
                if ($key === null || ! isset($enrollmentByKey[$key])) {
                    $validator->errors()->add(
                        "data.effectifs_edi.$schoolLevelGroup.$index.niveau",
                        'Cet effectif EDI doit correspondre à un niveau et à une série présents dans les effectifs généraux.',
                    );

                    continue;
                }

                foreach (['filles', 'garcons'] as $gender) {
                    if (
                        array_key_exists($gender, $ediRow)
                        && array_key_exists($gender, $enrollmentByKey[$key])
                        && (int) $ediRow[$gender] > (int) $enrollmentByKey[$key][$gender]
                    ) {
                        $validator->errors()->add(
                            "data.effectifs_edi.$schoolLevelGroup.$index.$gender",
                            'L’effectif EDI ne peut pas dépasser l’effectif total du même niveau et de la même série.',
                        );
                    }
                }
            }
        }
    }

    /**
     * Rejects duplicate subjects within a class timetable while allowing the same subject in other classes.
     *
     * @param  array<string, mixed>  $data
     */
    public static function validatePrimaryTimetableSubjects(array $data, Validator $validator): void
    {
        if ($validator->errors()->has('data.organisation_pedagogique.emplois_du_temps')) {
            return;
        }

        $organization = $data['organisation_pedagogique'] ?? null;
        $timetables = is_array($organization) ? ($organization['emplois_du_temps'] ?? []) : [];
        if (! is_array($timetables)) {
            return;
        }

        foreach ($timetables as $timetableIndex => $timetable) {
            if (! is_array($timetable)) {
                continue;
            }

            $subjects = [];
            foreach ($timetable['enseignants_par_matiere'] ?? [] as $subjectIndex => $subjectRow) {
                if (! is_array($subjectRow) || ! is_string($subjectRow['matiere'] ?? null)) {
                    continue;
                }

                $subject = mb_strtolower(trim($subjectRow['matiere']));
                if ($subject === '') {
                    continue;
                }

                if (isset($subjects[$subject])) {
                    $validator->errors()->add(
                        "data.organisation_pedagogique.emplois_du_temps.$timetableIndex.enseignants_par_matiere.$subjectIndex.matiere",
                        'Une matière ne peut apparaître qu’une seule fois dans l’emploi du temps de cette classe.',
                    );

                    continue;
                }

                $subjects[$subject] = true;
            }
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    private static function financialRules(): array
    {
        $financialRows = [
            'recettes' => [
                'frais_participation_scolarite',
                'autres_contributions_ce',
                'subvention_vacation',
                'subventions_collectivites_territoriales',
                'autres_recettes',
            ],
            'depenses' => [
                'reversement_10_pourcent_dr_dp',
                'salaires_personnel',
                'frais_vacation',
                'investissements_equipements',
                'autres_charges',
            ],
        ];
        $rules = [
            'data.situation_financiere' => ['sometimes', 'array:exercice_precedent,exercice_en_cours'],
        ];

        foreach (['exercice_precedent', 'exercice_en_cours'] as $year) {
            $rules["data.situation_financiere.$year"] = ['sometimes', 'array:recettes,depenses'];

            foreach ($financialRows as $category => $rows) {
                $rules["data.situation_financiere.$year.$category"] = [
                    'sometimes', 'array:'.implode(',', $rows),
                ];

                foreach ($rows as $row) {
                    $rules["data.situation_financiere.$year.$category.$row"] = [
                        'sometimes', 'numeric', 'min:0',
                    ];
                }
            }
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function hasValidStructure(
        array $data,
        AnnualReportType $reportType = AnnualReportType::Rentree,
        ?EtablissementType $etablissementType = null,
        ?string $etablissementStatus = null,
    ): bool {
        $allowedKeys = self::keysForType($reportType, $etablissementType, $etablissementStatus);

        if (array_diff(array_keys($data), $allowedKeys) !== []) {
            return false;
        }

        foreach ($allowedKeys as $key) {
            if (! array_key_exists($key, $data) || ! is_array($data[$key])) {
                return false;
            }
        }

        if (! in_array($etablissementStatus, ['public', 'prive'], true)) {
            return false;
        }

        if ($etablissementType === EtablissementType::Primaire) {
            return self::hasValidPrimarySubmissionData($data, $reportType, $etablissementStatus);
        }

        if ($etablissementType !== EtablissementType::Secondaire) {
            return true;
        }

        if (! self::hasValidSecondaryHeaderData(
            $data['identification'],
            $data['localisation'],
            $data['informations_generales'],
            $etablissementStatus,
        )) {
            return false;
        }

        if (! self::hasValidEnrollmentData($data['effectifs_eleves'])) {
            return false;
        }

        if (! self::hasValidEdiData($data['effectifs_edi'])) {
            return false;
        }

        if (! self::hasSecondaryEdiCountsWithinEnrollment($data['effectifs_eleves'], $data['effectifs_edi'])) {
            return false;
        }

        if (! self::hasValidTeachingStaffData($data['personnel_enseignant'])) {
            return false;
        }

        if (! self::hasValidManagementStaffData($data['personnel_direction'])) {
            return false;
        }

        if (! self::hasValidAdministrationStaffData($data['personnel_administration'])) {
            return false;
        }

        if (! self::hasValidSpecificStaffData($data['personnels_specifiques'])) {
            return false;
        }

        if (! self::hasValidSupportStaffData($data['personnels_appui_soutien'])) {
            return false;
        }

        if (! self::hasValidManagementBodyData($data['organes_gestion'])) {
            return false;
        }

        if (! self::hasCompleteSecondaryGovernanceInstances($data['organes_gestion'])) {
            return false;
        }

        if (! self::hasValidSecondaryStateAssignments($data['affectations_etat'], $etablissementStatus)) {
            return false;
        }

        if (! self::hasValidSecondaryTimetables($data['organisation_pedagogique'])) {
            return false;
        }

        if (! self::hasCompleteSecondaryTimetables($data['effectifs_eleves'], $data['organisation_pedagogique'])) {
            return false;
        }

        if (! self::hasValidSecondaryProfessorData($data['fiches_professeurs'])) {
            return false;
        }

        if (! self::hasValidSecondaryAncillarySections(
            $data['professeurs_principaux'],
            $data['matieres_specifiques'],
            $data['cours_soir'],
        )) {
            return false;
        }

        if (! self::hasValidActivitySection($data['preparation_rentree'], self::PREPARATION_ACTIVITIES)) {
            return false;
        }

        if (! self::hasValidActivitySection($data['deroulement_rentree'], self::START_OF_YEAR_ACTIVITIES)) {
            return false;
        }

        if (! self::hasValidEstablishmentOrganization($data['organisation_etablissement'])) {
            return false;
        }

        if (! self::hasValidPartnerships($data['partenariats'])) {
            return false;
        }

        if (! self::hasValidDifficulties($data['difficultes_solutions'])) {
            return false;
        }

        if (! self::hasValidVocationalEnrollment($data['eleves_metiers'])) {
            return false;
        }

        if ($etablissementStatus === 'public' && ! self::hasCompleteFinancialData($data['situation_financiere'])) {
            return false;
        }

        if (! self::hasValidContestResults($data['resultats_concours'])) {
            return false;
        }

        return $reportType !== AnnualReportType::Sortie || self::hasValidExamResults($data['resultats_examens']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, array<int, string>>
     */
    public static function submissionErrors(
        array $data,
        AnnualReportType $reportType,
        ?EtablissementType $etablissementType,
        ?string $etablissementStatus,
    ): array {
        $missingSections = self::missing($data, $reportType, $etablissementType, $etablissementStatus);
        if ($missingSections !== []) {
            return [
                'data' => ['Sections manquantes : '.implode(', ', $missingSections).'.'],
            ];
        }

        $allowedKeys = self::keysForType($reportType, $etablissementType, $etablissementStatus);
        if (array_diff(array_keys($data), $allowedKeys) !== []) {
            return ['data' => ['Le rapport contient des rubriques incompatibles avec sa structure scolaire.']];
        }

        foreach ($allowedKeys as $section) {
            if (! is_array($data[$section])) {
                return ["data.$section" => ['Cette rubrique doit contenir un objet de données valide.']];
            }
        }

        if (! in_array($etablissementStatus, ['public', 'prive'], true)) {
            return ['etablissement' => ['Le statut de l’établissement doit être défini avant la soumission.']];
        }

        if ($etablissementType === EtablissementType::Primaire) {
            $invalidField = null;
            if (! self::hasValidPrimarySubmissionData($data, $reportType, $etablissementStatus, $invalidField)) {
                return [($invalidField ?? 'data') => ['Cette rubrique est incomplète ou contient des données incohérentes.']];
            }

            return [];
        }

        return self::hasValidStructure($data, $reportType, $etablissementType, $etablissementStatus)
            ? []
            : ['data' => ['Les données du rapport sont incohérentes avec les règles de sa structure scolaire ou de son type.']];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function hasValidPrimarySubmissionData(
        array $data,
        AnnualReportType $reportType,
        ?string $etablissementStatus,
        ?string &$invalidField = null,
    ): bool {
        $expectedLevels = self::PRIMARY_LEVELS;
        $studentRows = $data['effectifs_eleves']['niveaux'] ?? null;
        $buildingCount = $data['effectifs_eleves']['infrastructures']['batiments'] ?? null;
        if (! is_array($studentRows) || ! array_is_list($studentRows) || count($studentRows) !== count($expectedLevels)) {
            return self::invalidPrimarySubmission($invalidField, 'data.effectifs_eleves.niveaux');
        }

        $studentsByLevel = [];
        foreach ($studentRows as $row) {
            if (
                ! is_array($row)
                || ! in_array($row['niveau'] ?? null, $expectedLevels, true)
                || isset($studentsByLevel[$row['niveau']])
                || ! self::isNonNegativeInteger($row['classes_pedagogiques'] ?? null)
                || ! self::isNonNegativeInteger($row['filles'] ?? null)
                || ! self::isNonNegativeInteger($row['garcons'] ?? null)
                || ! self::isNonNegativeInteger($row['salles_classe'] ?? null)
            ) {
                return self::invalidPrimarySubmission($invalidField, 'data.effectifs_eleves.niveaux');
            }

            $studentsByLevel[$row['niveau']] = $row;
        }

        if (array_diff($expectedLevels, array_keys($studentsByLevel)) !== [] || ! self::isNonNegativeInteger($buildingCount)) {
            return self::invalidPrimarySubmission($invalidField, 'data.effectifs_eleves.infrastructures.batiments');
        }

        $staff = $data['personnel_enseignant'] ?? [];
        if (! is_array($staff) || ! self::hasValidPrimaryTeacherCounts($staff['effectif_total'] ?? null)) {
            return self::invalidPrimarySubmission($invalidField, 'data.personnel_enseignant.effectif_total');
        }

        $staffRows = $staff['par_niveau'] ?? null;
        if (! is_array($staffRows) || ! array_is_list($staffRows) || count($staffRows) !== count($expectedLevels)) {
            return self::invalidPrimarySubmission($invalidField, 'data.personnel_enseignant.par_niveau');
        }

        $staffByLevel = [];
        foreach ($staffRows as $row) {
            if (
                ! is_array($row)
                || ! in_array($row['niveau'] ?? null, $expectedLevels, true)
                || isset($staffByLevel[$row['niveau']])
                || ! self::isNonNegativeInteger($row['enseignantes'] ?? null)
                || ! self::isNonNegativeInteger($row['enseignants'] ?? null)
            ) {
                return self::invalidPrimarySubmission($invalidField, 'data.personnel_enseignant.par_niveau');
            }

            $staffByLevel[$row['niveau']] = true;
        }

        if (array_diff($expectedLevels, array_keys($staffByLevel)) !== []) {
            return self::invalidPrimarySubmission($invalidField, 'data.personnel_enseignant.par_niveau');
        }

        $ediRows = $data['effectifs_edi']['niveaux'] ?? null;
        if (! is_array($ediRows) || ! array_is_list($ediRows) || count($ediRows) !== count($expectedLevels)) {
            return self::invalidPrimarySubmission($invalidField, 'data.effectifs_edi.niveaux');
        }

        $ediByLevel = [];
        foreach ($ediRows as $row) {
            if (
                ! is_array($row)
                || ! in_array($row['niveau'] ?? null, $expectedLevels, true)
                || isset($ediByLevel[$row['niveau']])
                || ! self::isNonNegativeInteger($row['filles'] ?? null)
                || ! self::isNonNegativeInteger($row['garcons'] ?? null)
            ) {
                return self::invalidPrimarySubmission($invalidField, 'data.effectifs_edi.niveaux');
            }

            $level = $studentsByLevel[$row['niveau']] ?? null;
            if (! is_array($level)) {
                return self::invalidPrimarySubmission($invalidField, 'data.effectifs_edi.niveaux');
            }

            if ($row['filles'] > $level['filles'] || $row['garcons'] > $level['garcons']) {
                return self::invalidPrimarySubmission($invalidField, 'data.effectifs_edi.niveaux');
            }

            $ediByLevel[$row['niveau']] = true;
        }

        if (array_diff($expectedLevels, array_keys($ediByLevel)) !== []) {
            return self::invalidPrimarySubmission($invalidField, 'data.effectifs_edi.niveaux');
        }

        $director = $data['personnel_direction']['directeur'] ?? null;
        if (
            ! is_array($director)
            || ! self::isNonEmptyString($director['nom_complet'] ?? null, 200)
            || ! in_array($director['sexe'] ?? null, ['femme', 'homme'], true)
            || ! self::isNonEmptyString($director['qualification'] ?? null, 150)
            || ! self::isBooleanValue($director['assure_classe'] ?? null)
        ) {
            return self::invalidPrimarySubmission($invalidField, 'data.personnel_direction.directeur');
        }

        $startDate = $data['deroulement_rentree']['date_debut_effectif_cours'] ?? null;
        if (! is_string($startDate) || ! self::isValidDate($startDate)) {
            return self::invalidPrimarySubmission($invalidField, 'data.deroulement_rentree.date_debut_effectif_cours');
        }

        $timetables = $data['organisation_pedagogique']['emplois_du_temps'] ?? null;
        $expectedTimetableCount = array_sum(array_column($studentsByLevel, 'classes_pedagogiques'));
        if (! is_array($timetables) || ! array_is_list($timetables) || count($timetables) !== $expectedTimetableCount) {
            return self::invalidPrimarySubmission($invalidField, 'data.organisation_pedagogique.emplois_du_temps');
        }

        $timetablesByLevel = array_fill_keys($expectedLevels, 0);
        $classNames = [];
        foreach ($timetables as $timetableIndex => $timetable) {
            if (
                ! is_array($timetable)
                || ! in_array($timetable['niveau'] ?? null, $expectedLevels, true)
                || ! self::isNonEmptyString($timetable['classe'] ?? null, 100)
                || ! is_array($timetable['grille'] ?? null)
                || ! self::isNonNegativeInteger($timetable['heures_dues'] ?? null)
                || ! self::isNonNegativeInteger($timetable['heures_assurees'] ?? null)
                || ! is_array($timetable['enseignants_par_matiere'] ?? null)
                || ! array_is_list($timetable['enseignants_par_matiere'])
                || $timetable['enseignants_par_matiere'] === []
                || (int) $timetable['heures_assurees'] > (int) $timetable['heures_dues']
            ) {
                return self::invalidPrimarySubmission(
                    $invalidField,
                    "data.organisation_pedagogique.emplois_du_temps.$timetableIndex",
                );
            }

            $hasScheduledActivity = false;
            foreach ($timetable['grille'] as $day => $periods) {
                if (! in_array($day, self::SCHOOL_DAYS, true) || ! is_array($periods)) {
                    return self::invalidPrimarySubmission(
                        $invalidField,
                        "data.organisation_pedagogique.emplois_du_temps.$timetableIndex.grille.$day",
                    );
                }

                foreach ($periods as $period => $activity) {
                    if (
                        ! in_array($period, self::PRIMARY_SCHOOL_PERIODS, true)
                        || ! is_string($activity)
                        || trim($activity) === ''
                    ) {
                        return self::invalidPrimarySubmission(
                            $invalidField,
                            "data.organisation_pedagogique.emplois_du_temps.$timetableIndex.grille.$day.$period",
                        );
                    }

                    $hasScheduledActivity = true;
                }
            }

            if (! $hasScheduledActivity) {
                return self::invalidPrimarySubmission(
                    $invalidField,
                    "data.organisation_pedagogique.emplois_du_temps.$timetableIndex.grille",
                );
            }

            foreach ($timetable['enseignants_par_matiere'] as $subjectIndex => $teacherBySubject) {
                if (
                    ! is_array($teacherBySubject)
                    || ! self::isNonEmptyString($teacherBySubject['matiere'] ?? null, 120)
                    || ! self::isNonEmptyString($teacherBySubject['enseignant'] ?? null, 200)
                ) {
                    return self::invalidPrimarySubmission(
                        $invalidField,
                        "data.organisation_pedagogique.emplois_du_temps.$timetableIndex.enseignants_par_matiere.$subjectIndex",
                    );
                }
            }

            $classKey = $timetable['niveau'].'|'.mb_strtolower(trim($timetable['classe']));
            if (isset($classNames[$classKey])) {
                return self::invalidPrimarySubmission(
                    $invalidField,
                    "data.organisation_pedagogique.emplois_du_temps.$timetableIndex.classe",
                );
            }
            $classNames[$classKey] = true;
            $timetablesByLevel[$timetable['niveau']]++;
        }

        foreach ($expectedLevels as $level) {
            $levelStudents = $studentsByLevel[$level] ?? null;
            if (! is_array($levelStudents) || $timetablesByLevel[$level] !== $levelStudents['classes_pedagogiques']) {
                return self::invalidPrimarySubmission($invalidField, 'data.organisation_pedagogique.emplois_du_temps');
            }
        }

        if (! self::hasCompletePrimaryManagementBodies($data['organes_gestion']['instances'] ?? null)) {
            return self::invalidPrimarySubmission($invalidField, 'data.organes_gestion.instances');
        }

        if ($reportType === AnnualReportType::Sortie && ! self::hasValidPrimaryExamResults($data['resultats_examens'] ?? [])) {
            return self::invalidPrimarySubmission($invalidField, 'data.resultats_examens.examens');
        }

        if ($etablissementStatus === 'public' && ! self::hasCompleteFinancialData($data['situation_financiere'] ?? [])) {
            return self::invalidPrimarySubmission($invalidField, 'data.situation_financiere');
        }

        return true;
    }

    /**
     * @param-out string $invalidField
     */
    private static function invalidPrimarySubmission(?string &$invalidField, string $field): bool
    {
        $invalidField = $field;

        return false;
    }

    private static function hasCompletePrimaryManagementBodies(mixed $instances): bool
    {
        if (! is_array($instances) || ! array_is_list($instances) || $instances === []) {
            return false;
        }

        foreach ($instances as $instance) {
            if (
                ! is_array($instance)
                || ! self::isNonEmptyString($instance['nom'] ?? null, 150)
                || ! self::isBooleanValue($instance['existe'] ?? null)
            ) {
                return false;
            }

            if (in_array($instance['existe'], [false, 0, '0'], true)) {
                if (! self::isNonEmptyString($instance['motif_absence'] ?? null, 1000)) {
                    return false;
                }

                continue;
            }

            if (
                ! is_array($instance['membres'] ?? null)
                || ! array_is_list($instance['membres'])
                || $instance['membres'] === []
            ) {
                return false;
            }

            foreach ($instance['membres'] as $member) {
                if (
                    ! is_array($member)
                    || ! self::isNonEmptyString($member['nom_complet'] ?? null, 200)
                    || ! self::isNonEmptyString($member['titre'] ?? null, 150)
                    || ! self::isNonEmptyString($member['statut'] ?? null, 120)
                    || ! self::isNonEmptyString($member['contact'] ?? null, 100)
                ) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    private static function managementBodyDraftRules(bool $withSecondaryStructures = false): array
    {
        $rules = [
            'data.organes_gestion' => ['sometimes', 'array:'.($withSecondaryStructures ? 'instances,structures' : 'instances')],
            'data.organes_gestion.instances' => ['sometimes', 'array', 'max:50'],
            'data.organes_gestion.instances.*' => [
                'sometimes', 'array:nom,existe,motif_absence'.($withSecondaryStructures ? '' : ',membres'),
            ],
            'data.organes_gestion.instances.*.nom' => ['sometimes', 'string', 'max:150'],
            'data.organes_gestion.instances.*.existe' => ['sometimes', 'boolean'],
            'data.organes_gestion.instances.*.motif_absence' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];

        if (! $withSecondaryStructures) {
            $rules += [
                'data.organes_gestion.instances.*.membres' => ['sometimes', 'array', 'max:100'],
                'data.organes_gestion.instances.*.membres.*' => [
                    'sometimes', 'array:nom_complet,titre,statut,contact',
                ],
                'data.organes_gestion.instances.*.membres.*.nom_complet' => ['sometimes', 'string', 'max:200'],
                'data.organes_gestion.instances.*.membres.*.titre' => ['sometimes', 'string', 'max:150'],
                'data.organes_gestion.instances.*.membres.*.statut' => ['sometimes', 'string', 'max:120'],
                'data.organes_gestion.instances.*.membres.*.contact' => ['sometimes', 'string', 'max:100'],
            ];
        }

        if ($withSecondaryStructures) {
            $rules += [
                'data.organes_gestion.structures' => ['sometimes', 'array', 'list', 'max:50'],
                'data.organes_gestion.structures.*' => ['sometimes', 'array:categorie,nom,membres'],
                'data.organes_gestion.structures.*.categorie' => ['sometimes', 'string', Rule::in(['statutaire', 'autre'])],
                'data.organes_gestion.structures.*.nom' => ['sometimes', 'string', 'max:150'],
                'data.organes_gestion.structures.*.membres' => ['sometimes', 'array', 'list', 'max:100'],
                'data.organes_gestion.structures.*.membres.*' => [
                    'sometimes', 'array:nom_complet,titre,statut,contact',
                ],
                'data.organes_gestion.structures.*.membres.*.nom_complet' => ['sometimes', 'string', 'max:200'],
                'data.organes_gestion.structures.*.membres.*.titre' => ['sometimes', 'string', 'max:150'],
                'data.organes_gestion.structures.*.membres.*.statut' => ['sometimes', 'string', 'max:120'],
                'data.organes_gestion.structures.*.membres.*.contact' => ['sometimes', 'string', 'max:100'],
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, array<int, string>>
     */
    private static function stateAssignmentDraftRules(?string $etablissementStatus): array
    {
        $allowedScope = match ($etablissementStatus) {
            'public' => 'public',
            'prive' => 'prive',
            default => 'public,prive',
        };

        $rules = [
            'data.affectations_etat' => ['sometimes', "array:$allowedScope"],
        ];

        if ($etablissementStatus !== 'prive') {
            $rules += [
                'data.affectations_etat.public' => ['sometimes', 'array:admissions'],
                'data.affectations_etat.public.admissions' => ['sometimes', 'array', 'list', 'max:3'],
                'data.affectations_etat.public.admissions.*' => [
                    'sometimes', 'array:examen,affectes_commission,recus_transfert,presents_15_novembre',
                ],
                'data.affectations_etat.public.admissions.*.examen' => [
                    'sometimes', 'string', 'in:entree_6e,entree_2nde,entree_1ere_bac_pro',
                ],
                'data.affectations_etat.public.admissions.*.affectes_commission' => ['sometimes', 'integer', 'min:0'],
                'data.affectations_etat.public.admissions.*.recus_transfert' => ['sometimes', 'integer', 'min:0'],
                'data.affectations_etat.public.admissions.*.presents_15_novembre' => ['sometimes', 'integer', 'min:0'],
            ];
        }

        if ($etablissementStatus !== 'public') {
            $rules += [
                'data.affectations_etat.prive' => ['sometimes', 'array:post_primaire,secondaire'],
                'data.affectations_etat.prive.post_primaire' => ['sometimes', 'array', 'list', 'max:4'],
                'data.affectations_etat.prive.post_primaire.*' => ['sometimes', 'array:niveau,anciens,nouveaux'],
                'data.affectations_etat.prive.post_primaire.*.niveau' => ['sometimes', 'string', 'in:6e,5e,4e,3e'],
                'data.affectations_etat.prive.secondaire' => ['sometimes', 'array', 'list', 'max:11'],
                'data.affectations_etat.prive.secondaire.*' => ['sometimes', 'array:niveau,serie,anciens,nouveaux'],
                'data.affectations_etat.prive.secondaire.*.niveau' => ['sometimes', 'string', 'in:2nde,1ere,tle'],
                'data.affectations_etat.prive.secondaire.*.serie' => [
                    'sometimes', 'string', 'in:A,C,D',
                ],
            ];

            foreach (['post_primaire', 'secondaire'] as $levelGroup) {
                foreach (['anciens', 'nouveaux'] as $studentCategory) {
                    $countsPath = "data.affectations_etat.prive.$levelGroup.*.$studentCategory";
                    $rules[$countsPath] = ['sometimes', 'array:filles,garcons'];
                    $rules["$countsPath.filles"] = ['sometimes', 'integer', 'min:0'];
                    $rules["$countsPath.garcons"] = ['sometimes', 'integer', 'min:0'];
                }
            }
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $assignments
     */
    private static function hasValidSecondaryStateAssignments(array $assignments, string $etablissementStatus): bool
    {
        if ($assignments === []) {
            return true;
        }

        if ($etablissementStatus === 'public') {
            if (array_diff(array_keys($assignments), ['public']) !== []) {
                return false;
            }

            $publicAssignments = $assignments['public'] ?? null;
            $admissions = is_array($publicAssignments) ? ($publicAssignments['admissions'] ?? null) : null;

            if (
                ! is_array($publicAssignments)
                || array_diff(array_keys($publicAssignments), ['admissions']) !== []
                || ! is_array($admissions)
                || ! array_is_list($admissions)
                || count($admissions) > 3
            ) {
                return false;
            }

            $seenExams = [];
            foreach ($admissions as $admission) {
                $exam = is_array($admission) ? ($admission['examen'] ?? null) : null;
                if (
                    ! is_array($admission)
                    || array_diff(array_keys($admission), ['examen', 'affectes_commission', 'recus_transfert', 'presents_15_novembre']) !== []
                    || ! in_array($exam, ['entree_6e', 'entree_2nde', 'entree_1ere_bac_pro'], true)
                    || isset($seenExams[$exam])
                ) {
                    return false;
                }

                $seenExams[$exam] = true;
                foreach (['affectes_commission', 'recus_transfert', 'presents_15_novembre'] as $countField) {
                    if (array_key_exists($countField, $admission) && ! self::isNonNegativeInteger($admission[$countField])) {
                        return false;
                    }
                }
            }

            return true;
        }

        if ($etablissementStatus !== 'prive' || array_diff(array_keys($assignments), ['prive']) !== []) {
            return false;
        }

        $privateAssignments = $assignments['prive'] ?? null;
        if (
            ! is_array($privateAssignments)
            || array_diff(array_keys($privateAssignments), ['post_primaire', 'secondaire']) !== []
        ) {
            return false;
        }

        foreach (['post_primaire', 'secondaire'] as $levelGroup) {
            $rows = $privateAssignments[$levelGroup] ?? [];
            if (! is_array($rows) || ! array_is_list($rows) || count($rows) > ($levelGroup === 'post_primaire' ? 4 : 11)) {
                return false;
            }

            $seenLevels = [];
            foreach ($rows as $row) {
                $level = is_array($row) ? ($row['niveau'] ?? null) : null;
                $allowedLevels = $levelGroup === 'post_primaire' ? ['6e', '5e', '4e', '3e'] : ['2nde', '1ere', 'tle'];
                $allowedKeys = $levelGroup === 'post_primaire'
                    ? ['niveau', 'anciens', 'nouveaux']
                    : ['niveau', 'serie', 'anciens', 'nouveaux'];
                if (
                    ! is_array($row)
                    || array_diff(array_keys($row), $allowedKeys) !== []
                    || ! in_array($level, $allowedLevels, true)
                ) {
                    return false;
                }

                $series = $row['serie'] ?? null;
                if ($levelGroup === 'secondaire') {
                    $allowedSeries = match ($level) {
                        '2nde', '1ere' => ['A', 'C'],
                        'tle' => ['A', 'C', 'D'],
                        default => [],
                    };
                    if (! in_array($series, $allowedSeries, true)) {
                        return false;
                    }
                }

                $key = $levelGroup === 'post_primaire' ? $level : $level.'-'.$series;
                if (isset($seenLevels[$key])) {
                    return false;
                }
                $seenLevels[$key] = true;

                foreach (['anciens', 'nouveaux'] as $studentCategory) {
                    if (array_key_exists($studentCategory, $row) && ! self::hasValidGenderCounts($row[$studentCategory])) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    private static function hasValidManagementBodyData(mixed $managementBodies): bool
    {
        if ($managementBodies === []) {
            return true;
        }

        if (
            ! is_array($managementBodies)
            || array_diff(array_keys($managementBodies), ['instances', 'structures']) !== []
            || ! is_array($managementBodies['instances'] ?? null)
            || ! array_is_list($managementBodies['instances'])
            || count($managementBodies['instances']) > 50
        ) {
            return false;
        }

        foreach ($managementBodies['instances'] as $instance) {
            if (
                ! is_array($instance)
                || array_diff(array_keys($instance), ['nom', 'existe', 'motif_absence']) !== []
                || (isset($instance['nom']) && (! is_string($instance['nom']) || mb_strlen($instance['nom']) > 150))
                || (isset($instance['existe']) && ! self::isBooleanValue($instance['existe']))
                || (isset($instance['motif_absence']) && ! self::isNullableText($instance['motif_absence'], 1000))
            ) {
                return false;
            }
        }

        return self::hasValidSecondaryStructures($managementBodies['structures'] ?? []);
    }

    private static function hasValidSecondaryStructures(mixed $structures): bool
    {
        if (! is_array($structures) || ! array_is_list($structures) || count($structures) > 50) {
            return false;
        }

        $seenNames = [];
        $statutoryNames = array_map(self::normalizeGovernanceInstanceName(...), self::SECONDARY_STATUTORY_BODIES);

        foreach ($structures as $structure) {
            if (
                ! is_array($structure)
                || array_diff(array_keys($structure), ['categorie', 'nom', 'membres']) !== []
                || ! in_array($structure['categorie'] ?? null, ['statutaire', 'autre'], true)
                || ! self::isNonEmptyString($structure['nom'] ?? null, 150)
            ) {
                return false;
            }

            $normalizedName = self::normalizeGovernanceInstanceName($structure['nom']);
            if (
                isset($seenNames[$normalizedName])
                || ($structure['categorie'] === 'statutaire' && ! in_array($normalizedName, $statutoryNames, true))
                || ($structure['categorie'] === 'autre' && in_array($normalizedName, $statutoryNames, true))
            ) {
                return false;
            }
            $seenNames[$normalizedName] = true;

            $members = $structure['membres'] ?? null;
            if (! is_array($members) || ! array_is_list($members) || $members === [] || count($members) > 100) {
                return false;
            }

            foreach ($members as $member) {
                if (
                    ! is_array($member)
                    || array_diff(array_keys($member), ['nom_complet', 'titre', 'statut', 'contact']) !== []
                    || ! self::isNonEmptyString($member['nom_complet'] ?? null, 200)
                    || ! self::isNonEmptyString($member['titre'] ?? null, 150)
                    || ! self::isNonEmptyString($member['statut'] ?? null, 120)
                    || ! self::isNonEmptyString($member['contact'] ?? null, 100)
                ) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $managementBodies
     */
    private static function hasCompleteSecondaryGovernanceInstances(array $managementBodies): bool
    {
        $instances = $managementBodies['instances'] ?? null;

        if (! is_array($instances) || ! array_is_list($instances) || count($instances) !== count(self::SECONDARY_GOVERNANCE_INSTANCES)) {
            return false;
        }

        $instancesByName = [];
        foreach ($instances as $instance) {
            $name = is_array($instance) ? ($instance['nom'] ?? null) : null;
            if (! is_string($name)) {
                return false;
            }

            $normalizedName = self::normalizeGovernanceInstanceName($name);
            if (isset($instancesByName[$normalizedName])) {
                return false;
            }

            $instancesByName[$normalizedName] = $instance;
        }

        foreach (self::SECONDARY_GOVERNANCE_INSTANCES as $requiredName) {
            $normalizedName = self::normalizeGovernanceInstanceName($requiredName);
            $instance = $instancesByName[$normalizedName] ?? null;

            if (
                ! is_array($instance)
                || ! array_key_exists('existe', $instance)
                || ! self::isBooleanValue($instance['existe'])
            ) {
                return false;
            }

            if (
                ! in_array($instance['existe'], [true, 1, '1'], true)
                && ! self::isNonEmptyString($instance['motif_absence'] ?? null, 1000)
            ) {
                return false;
            }
        }

        return true;
    }

    private static function normalizeGovernanceInstanceName(string $name): string
    {
        $asciiName = Str::ascii(mb_strtolower(trim($name)));

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $asciiName) ?? '');
    }

    /**
     * @param  array<string, mixed>  $organization
     */
    private static function hasValidSecondaryTimetables(array $organization): bool
    {
        if ($organization === []) {
            return true;
        }

        $timetables = $organization['emplois_du_temps'] ?? null;

        if (
            array_diff(array_keys($organization), ['emplois_du_temps']) !== []
            || ! is_array($timetables)
            || ! array_is_list($timetables)
            || count($timetables) > 100
        ) {
            return false;
        }

        foreach ($timetables as $timetable) {
            if (
                ! is_array($timetable)
                || array_diff(array_keys($timetable), ['niveau', 'serie', 'classe', 'grille']) !== []
                || (isset($timetable['niveau']) && ! in_array($timetable['niveau'], self::SECONDARY_LEVELS, true))
                || (isset($timetable['serie']) && ! in_array($timetable['serie'], ['A', 'A_prime', 'C', 'C_prime', 'D', 'D_prime', '1', '2'], true))
                || (isset($timetable['classe']) && (! is_string($timetable['classe']) || mb_strlen($timetable['classe']) > 100))
            ) {
                return false;
            }

            $grid = $timetable['grille'] ?? [];
            if (! is_array($grid) || array_diff(array_keys($grid), self::SCHOOL_DAYS) !== []) {
                return false;
            }

            foreach ($grid as $periods) {
                if (! is_array($periods) || array_diff(array_keys($periods), self::SECONDARY_SCHOOL_PERIODS) !== []) {
                    return false;
                }

                foreach ($periods as $activity) {
                    if ($activity !== null && (! is_string($activity) || mb_strlen($activity) > 120)) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $identification
     * @param  array<string, mixed>  $localization
     * @param  array<string, mixed>  $generalInformation
     * @param  'public'|'prive'  $etablissementStatus
     */
    private static function hasValidSecondaryHeaderData(
        array $identification,
        array $localization,
        array $generalInformation,
        string $etablissementStatus,
    ): bool {
        if (
            array_diff(array_keys($identification), ['administrative_code', 'opening_act_reference']) !== []
            || ! self::isNonEmptyString($identification['administrative_code'] ?? null, 50)
            || ! self::isNullableText($identification['opening_act_reference'] ?? null, 500)
        ) {
            return false;
        }

        $localizationTextLimits = [
            'region' => 150,
            'province' => 150,
            'commune' => 150,
            'arrondissement' => 150,
            'secteur' => 150,
            'village' => 150,
            'postal_box' => 50,
            'street' => 200,
            'telephone' => 30,
            'head_of_establishment' => 200,
            'head_whatsapp' => 30,
            'founder_name' => 200,
            'founder_whatsapp' => 30,
        ];
        $allowedLocalizationKeys = [...array_keys($localizationTextLimits), 'distance_to_authority_km', 'email', 'website'];

        if (
            array_diff(array_keys($localization), $allowedLocalizationKeys) !== []
            || ! self::isNonEmptyString($localization['region'] ?? null, 150)
            || ! self::isNonEmptyString($localization['province'] ?? null, 150)
            || ! self::isNonEmptyString($localization['commune'] ?? null, 150)
            || ! self::isNonEmptyString($localization['arrondissement'] ?? null, 150)
            || (! self::isNonEmptyString($localization['secteur'] ?? null, 150)
                && ! self::isNonEmptyString($localization['village'] ?? null, 150))
        ) {
            return false;
        }

        foreach ($localizationTextLimits as $field => $maximumLength) {
            if (array_key_exists($field, $localization) && ! self::isNullableText($localization[$field], $maximumLength)) {
                return false;
            }
        }

        if (
            array_key_exists('distance_to_authority_km', $localization)
            && $localization['distance_to_authority_km'] !== null
            && (! is_numeric($localization['distance_to_authority_km']) || $localization['distance_to_authority_km'] < 0)
        ) {
            return false;
        }

        foreach (['email', 'website'] as $field) {
            if (array_key_exists($field, $localization) && ! self::isNullableText($localization[$field], 255)) {
                return false;
            }
        }

        if (
            (isset($localization['email']) && $localization['email'] !== '' && filter_var($localization['email'], FILTER_VALIDATE_EMAIL) === false)
            || (isset($localization['website']) && $localization['website'] !== '' && filter_var($localization['website'], FILTER_VALIDATE_URL) === false)
        ) {
            return false;
        }

        $allowedTeachingTypes = ['laic', 'franco_arabe', 'catholique', 'protestant', 'islamique'];
        $teachingTypes = $generalInformation['types_enseignement'] ?? null;

        if (
            array_diff(array_keys($generalInformation), ['types_enseignement']) !== []
            || ! is_array($teachingTypes)
            || ! array_is_list($teachingTypes)
            || $teachingTypes === []
        ) {
            return false;
        }

        $seenTeachingTypes = [];
        foreach ($teachingTypes as $teachingType) {
            $allowedKeys = $etablissementStatus === 'public'
                ? ['type', 'polyvalent']
                : ['type', 'polyvalent', 'conventionne'];

            if (
                ! is_array($teachingType)
                || array_diff(array_keys($teachingType), $allowedKeys) !== []
                || array_diff($allowedKeys, array_keys($teachingType)) !== []
                || ! is_string($teachingType['type'] ?? null)
                || ! in_array($teachingType['type'], $allowedTeachingTypes, true)
                || ! self::isBooleanValue($teachingType['polyvalent'] ?? null)
                || ($etablissementStatus === 'prive' && ! self::isBooleanValue($teachingType['conventionne'] ?? null))
                || isset($seenTeachingTypes[$teachingType['type']])
            ) {
                return false;
            }

            $seenTeachingTypes[$teachingType['type']] = true;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $enrollment
     * @param  array<string, mixed>  $organization
     */
    private static function hasCompleteSecondaryTimetables(array $enrollment, array $organization): bool
    {
        $expectedCounts = [];

        if (! is_array($enrollment['post_primaire'] ?? null) || ! is_array($enrollment['secondaire'] ?? null)) {
            return false;
        }

        foreach ($enrollment['post_primaire'] as $level) {
            if (
                ! is_array($level)
                || ! is_string($level['niveau'] ?? null)
                || ! self::isNonNegativeInteger($level['nombre_classes'] ?? null)
            ) {
                return false;
            }

            $expectedCounts['post_primaire|'.$level['niveau']] = (int) $level['nombre_classes'];
        }

        foreach ($enrollment['secondaire'] as $level) {
            if (
                ! is_array($level)
                || ! is_string($level['niveau'] ?? null)
                || ! is_string($level['serie'] ?? null)
                || ! self::isNonNegativeInteger($level['nombre_classes'] ?? null)
            ) {
                return false;
            }

            $expectedCounts['secondaire|'.$level['niveau'].'|'.$level['serie']] = (int) $level['nombre_classes'];
        }

        $timetables = $organization['emplois_du_temps'] ?? [];
        if (! is_array($timetables)) {
            return false;
        }

        $actualCounts = [];
        $classNames = [];

        foreach ($timetables as $timetable) {
            if (! is_array($timetable)) {
                return false;
            }

            $level = $timetable['niveau'] ?? null;
            $className = $timetable['classe'] ?? null;
            $isPostPrimary = in_array($level, ['6e', '5e', '4e', '3e'], true);

            if (
                ! is_string($level)
                || ! is_string($className)
                || trim($className) === ''
                || ! is_array($timetable['grille'] ?? null)
                || ($isPostPrimary && array_key_exists('serie', $timetable))
                || (! $isPostPrimary && ! is_string($timetable['serie'] ?? null))
            ) {
                return false;
            }

            $groupKey = $isPostPrimary
                ? 'post_primaire|'.$level
                : 'secondaire|'.$level.'|'.$timetable['serie'];

            if (! array_key_exists($groupKey, $expectedCounts)) {
                return false;
            }

            $normalizedClassName = mb_strtolower(trim($className));
            if (isset($classNames[$groupKey][$normalizedClassName])) {
                return false;
            }
            $classNames[$groupKey][$normalizedClassName] = true;

            $hasScheduledActivity = false;
            foreach ($timetable['grille'] as $periods) {
                if (! is_array($periods)) {
                    return false;
                }

                foreach ($periods as $activity) {
                    if (is_string($activity) && trim($activity) !== '') {
                        $hasScheduledActivity = true;
                    }
                }
            }

            if (! $hasScheduledActivity) {
                return false;
            }

            $actualCounts[$groupKey] = ($actualCounts[$groupKey] ?? 0) + 1;
            if ($actualCounts[$groupKey] > $expectedCounts[$groupKey]) {
                return false;
            }
        }

        foreach ($expectedCounts as $groupKey => $expectedCount) {
            if (($actualCounts[$groupKey] ?? 0) !== $expectedCount) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $teacherSection
     */
    private static function hasValidSecondaryProfessorData(array $teacherSection): bool
    {
        if ($teacherSection === []) {
            return true;
        }

        $teachers = $teacherSection['professeurs'] ?? null;
        $allowedTeacherKeys = [
            'nom_complet', 'matricule', 'contact', 'date_naissance', 'lieu_naissance', 'sexe',
            'disciplines_enseignees', 'titre_capacite', 'diplome_plus_eleve',
            'date_prise_service_etablissement', 'date_entree_fonction_publique',
            'reference_autorisation_enseigner', 'statut', 'second_etablissement', 'emploi_du_temps',
        ];

        if (
            array_diff(array_keys($teacherSection), ['professeurs']) !== []
            || ! is_array($teachers)
            || ! array_is_list($teachers)
            || count($teachers) > 500
        ) {
            return false;
        }

        foreach ($teachers as $teacher) {
            if (! is_array($teacher) || array_diff(array_keys($teacher), $allowedTeacherKeys) !== []) {
                return false;
            }

            foreach ([
                'nom_complet' => 200,
                'matricule' => 100,
                'contact' => 100,
                'lieu_naissance' => 200,
                'titre_capacite' => 200,
                'diplome_plus_eleve' => 200,
                'reference_autorisation_enseigner' => 200,
                'second_etablissement' => 200,
            ] as $field => $maximumLength) {
                if (array_key_exists($field, $teacher) && ! self::isNullableText($teacher[$field], $maximumLength)) {
                    return false;
                }
            }

            foreach (['date_naissance', 'date_prise_service_etablissement', 'date_entree_fonction_publique'] as $dateField) {
                if (
                    array_key_exists($dateField, $teacher)
                    && $teacher[$dateField] !== null
                    && (! is_string($teacher[$dateField]) || ! self::isValidDate($teacher[$dateField]))
                ) {
                    return false;
                }
            }

            if (
                (isset($teacher['sexe']) && ! in_array($teacher['sexe'], ['femme', 'homme'], true))
                || (isset($teacher['statut']) && ! in_array($teacher['statut'], self::TEACHER_STATUSES, true))
            ) {
                return false;
            }

            if (array_key_exists('disciplines_enseignees', $teacher)) {
                $disciplines = $teacher['disciplines_enseignees'];
                if (! is_array($disciplines) || ! array_is_list($disciplines) || count($disciplines) > 30) {
                    return false;
                }

                foreach ($disciplines as $discipline) {
                    if (! is_string($discipline) || mb_strlen($discipline) > 120) {
                        return false;
                    }
                }
            }

            if (! self::hasValidSecondaryTeacherSchedule($teacher['emploi_du_temps'] ?? [])) {
                return false;
            }
        }

        return true;
    }

    private static function hasValidSecondaryTeacherSchedule(mixed $schedule): bool
    {
        if ($schedule === []) {
            return true;
        }

        if (
            ! is_array($schedule)
            || array_diff(array_keys($schedule), ['grille', 'heures_dues', 'heures_assurees']) !== []
        ) {
            return false;
        }

        foreach (['heures_dues', 'heures_assurees'] as $hoursField) {
            if (array_key_exists($hoursField, $schedule) && ! self::isNonNegativeInteger($schedule[$hoursField])) {
                return false;
            }
        }

        if (
            isset($schedule['heures_dues'], $schedule['heures_assurees'])
            && $schedule['heures_assurees'] > $schedule['heures_dues']
        ) {
            return false;
        }

        $grid = $schedule['grille'] ?? [];
        if (! is_array($grid) || array_diff(array_keys($grid), self::SCHOOL_DAYS) !== []) {
            return false;
        }

        foreach ($grid as $periods) {
            if (! is_array($periods) || array_diff(array_keys($periods), self::SECONDARY_SCHOOL_PERIODS) !== []) {
                return false;
            }

            foreach ($periods as $activity) {
                if ($activity !== null && (! is_string($activity) || mb_strlen($activity) > 120)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $headTeachers
     * @param  array<string, mixed>  $specificSubjects
     * @param  array<string, mixed>  $eveningCourses
     */
    private static function hasValidSecondaryAncillarySections(
        array $headTeachers,
        array $specificSubjects,
        array $eveningCourses,
    ): bool {
        if ($headTeachers !== []) {
            $teachers = $headTeachers['professeurs'] ?? null;
            if (
                array_diff(array_keys($headTeachers), ['professeurs']) !== []
                || ! is_array($teachers)
                || ! array_is_list($teachers)
                || count($teachers) > 100
            ) {
                return false;
            }

            foreach ($teachers as $teacher) {
                if (
                    ! is_array($teacher)
                    || array_diff(array_keys($teacher), ['classe', 'nom_complet']) !== []
                    || (isset($teacher['classe']) && (! is_string($teacher['classe']) || mb_strlen($teacher['classe']) > 100))
                    || (isset($teacher['nom_complet']) && (! is_string($teacher['nom_complet']) || mb_strlen($teacher['nom_complet']) > 200))
                ) {
                    return false;
                }
            }
        }

        if ($specificSubjects !== []) {
            $subjects = $specificSubjects['matieres'] ?? null;
            if (
                array_diff(array_keys($specificSubjects), ['matieres']) !== []
                || ! is_array($subjects)
                || ! array_is_list($subjects)
                || count($subjects) > 100
            ) {
                return false;
            }

            foreach ($subjects as $subject) {
                if (! is_string($subject) || mb_strlen($subject) > 150) {
                    return false;
                }
            }
        }

        return self::hasValidEveningCourseData($eveningCourses);
    }

    /**
     * @param  array<string, mixed>  $eveningCourses
     */
    private static function hasValidEveningCourseData(array $eveningCourses): bool
    {
        if ($eveningCourses === []) {
            return true;
        }

        $allowedKeys = [
            'existe', 'annee_ouverture', 'reference', 'organisateur', 'autre_organisateur',
            'denomination', 'directeur_nom_complet', 'directeur_contact', 'effectifs',
        ];

        if (array_diff(array_keys($eveningCourses), $allowedKeys) !== []) {
            return false;
        }

        if (isset($eveningCourses['existe']) && ! self::isBooleanValue($eveningCourses['existe'])) {
            return false;
        }

        if (isset($eveningCourses['annee_ouverture']) && (
            ! self::isNonNegativeInteger($eveningCourses['annee_ouverture'])
            || $eveningCourses['annee_ouverture'] < 1900
            || $eveningCourses['annee_ouverture'] > 2100
        )) {
            return false;
        }

        foreach ([
            'reference' => 200,
            'autre_organisateur' => 200,
            'denomination' => 200,
            'directeur_nom_complet' => 200,
            'directeur_contact' => 100,
        ] as $field => $maximumLength) {
            if (array_key_exists($field, $eveningCourses) && ! self::isNullableText($eveningCourses[$field], $maximumLength)) {
                return false;
            }
        }

        if (
            isset($eveningCourses['organisateur'])
            && ! in_array($eveningCourses['organisateur'], ['syndicat', 'association', 'fondateur', 'autres'], true)
        ) {
            return false;
        }

        $enrollmentRows = $eveningCourses['effectifs'] ?? [];
        if (! is_array($enrollmentRows) || ! array_is_list($enrollmentRows) || count($enrollmentRows) > 100) {
            return false;
        }

        foreach ($enrollmentRows as $enrollment) {
            if (
                ! is_array($enrollment)
                || array_diff(array_keys($enrollment), ['niveau', 'serie', 'nombre_classes', 'filles', 'garcons']) !== []
                || (isset($enrollment['niveau']) && ! in_array($enrollment['niveau'], self::SECONDARY_LEVELS, true))
                || (isset($enrollment['serie']) && ! in_array($enrollment['serie'], ['A', 'A_prime', 'C', 'C_prime', 'D', 'D_prime', '1', '2'], true))
            ) {
                return false;
            }

            foreach (['nombre_classes', 'filles', 'garcons'] as $countField) {
                if (array_key_exists($countField, $enrollment) && ! self::isNonNegativeInteger($enrollment[$countField])) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $examResults
     */
    private static function hasValidPrimaryExamResults(array $examResults): bool
    {
        if (! self::hasValidExamResults($examResults)) {
            return false;
        }

        foreach ($examResults['examens'] as $examResult) {
            if (mb_strtoupper(trim($examResult['examen'])) === 'CEP') {
                return true;
            }
        }

        return false;
    }

    private static function isValidDate(string $date): bool
    {
        $parsedDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $errors = \DateTimeImmutable::getLastErrors();

        return $parsedDate !== false
            && $parsedDate->format('Y-m-d') === $date
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
    }

    private static function hasValidPrimaryTeacherCounts(mixed $counts): bool
    {
        return is_array($counts)
            && array_diff(array_keys($counts), ['enseignantes', 'enseignants']) === []
            && array_key_exists('enseignantes', $counts)
            && array_key_exists('enseignants', $counts)
            && self::isNonNegativeInteger($counts['enseignantes'])
            && self::isNonNegativeInteger($counts['enseignants']);
    }

    /**
     * @param  array<string, mixed>  $financialData
     */
    private static function hasCompleteFinancialData(array $financialData): bool
    {
        $rows = [
            'recettes' => ['frais_participation_scolarite', 'autres_contributions_ce', 'subvention_vacation', 'subventions_collectivites_territoriales', 'autres_recettes'],
            'depenses' => ['reversement_10_pourcent_dr_dp', 'salaires_personnel', 'frais_vacation', 'investissements_equipements'],
        ];

        foreach (['exercice_precedent', 'exercice_en_cours'] as $year) {
            foreach ($rows as $category => $categoryRows) {
                if (! is_array($financialData[$year][$category] ?? null)) {
                    return false;
                }

                foreach ($categoryRows as $row) {
                    if (! isset($financialData[$year][$category][$row]) || ! is_numeric($financialData[$year][$category][$row]) || $financialData[$year][$category][$row] < 0) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $enrollment
     */
    private static function hasValidEnrollmentData(array $enrollment): bool
    {
        $allowedKeys = ['post_primaire', 'secondaire', 'infrastructures'];

        if (
            array_diff(array_keys($enrollment), $allowedKeys) !== []
            || ! isset($enrollment['post_primaire'], $enrollment['secondaire'], $enrollment['infrastructures'])
            || ! is_array($enrollment['post_primaire'])
            || ! array_is_list($enrollment['post_primaire'])
            || ! is_array($enrollment['secondaire'])
            || ! array_is_list($enrollment['secondaire'])
            || ! is_array($enrollment['infrastructures'])
        ) {
            return false;
        }

        if ($enrollment['post_primaire'] === [] && $enrollment['secondaire'] === []) {
            return false;
        }

        $postPrimaryLevels = [];

        foreach ($enrollment['post_primaire'] as $level) {
            if (
                ! is_array($level)
                || array_diff(array_keys($level), ['niveau', 'nombre_classes', 'filles', 'garcons']) !== []
                || ! in_array($level['niveau'] ?? null, ['6e', '5e', '4e', '3e'], true)
                || isset($postPrimaryLevels[$level['niveau']])
                || ! self::hasValidStudentCounts($level)
            ) {
                return false;
            }

            $postPrimaryLevels[$level['niveau']] = true;
        }

        $secondarySeries = [];

        foreach ($enrollment['secondaire'] as $level) {
            $grade = is_array($level) ? ($level['niveau'] ?? null) : null;
            $series = is_array($level) ? ($level['serie'] ?? null) : null;
            $seriesKey = is_string($grade) && is_string($series) ? $grade.'|'.$series : null;

            if (
                ! is_array($level)
                || array_diff(array_keys($level), ['niveau', 'serie', 'nombre_classes', 'filles', 'garcons']) !== []
                || ! self::isValidSecondarySeries($grade, $series)
                || $seriesKey === null
                || isset($secondarySeries[$seriesKey])
                || ! self::hasValidStudentCounts($level)
            ) {
                return false;
            }

            $secondarySeries[$seriesKey] = true;
        }

        $infrastructureKeys = [
            'salles_abri_precaire',
            'salles_emprunt',
            'salles_non_utilisees',
        ];

        if (
            array_diff(array_keys($enrollment['infrastructures']), $infrastructureKeys) !== []
            || array_diff($infrastructureKeys, array_keys($enrollment['infrastructures'])) !== []
        ) {
            return false;
        }

        foreach ($infrastructureKeys as $key) {
            if (! self::isNonNegativeInteger($enrollment['infrastructures'][$key])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $ediData
     */
    private static function hasValidEdiData(array $ediData): bool
    {
        $categories = ['post_primaire', 'secondaire'];

        if (
            array_diff(array_keys($ediData), $categories) !== []
            || array_diff($categories, array_keys($ediData)) !== []
            || ! is_array($ediData['post_primaire'])
            || ! array_is_list($ediData['post_primaire'])
            || ! is_array($ediData['secondaire'])
            || ! array_is_list($ediData['secondaire'])
        ) {
            return false;
        }

        $postPrimaryLevels = [];

        foreach ($ediData['post_primaire'] as $level) {
            if (
                ! is_array($level)
                || array_diff(array_keys($level), ['niveau', 'filles', 'garcons']) !== []
                || ! in_array($level['niveau'] ?? null, ['6e', '5e', '4e', '3e'], true)
                || isset($postPrimaryLevels[$level['niveau']])
                || ! self::isNonNegativeInteger($level['filles'] ?? null)
                || ! self::isNonNegativeInteger($level['garcons'] ?? null)
            ) {
                return false;
            }

            $postPrimaryLevels[$level['niveau']] = true;
        }

        $secondarySeries = [];

        foreach ($ediData['secondaire'] as $level) {
            $grade = is_array($level) ? ($level['niveau'] ?? null) : null;
            $series = is_array($level) ? ($level['serie'] ?? null) : null;
            $seriesKey = is_string($grade) && is_string($series) ? $grade.'|'.$series : null;

            if (
                ! is_array($level)
                || array_diff(array_keys($level), ['niveau', 'serie', 'filles', 'garcons']) !== []
                || ! self::isValidSecondarySeries($grade, $series)
                || $seriesKey === null
                || isset($secondarySeries[$seriesKey])
                || ! self::isNonNegativeInteger($level['filles'] ?? null)
                || ! self::isNonNegativeInteger($level['garcons'] ?? null)
            ) {
                return false;
            }

            $secondarySeries[$seriesKey] = true;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $enrollmentData
     * @param  array<string, mixed>  $ediData
     */
    private static function hasSecondaryEdiCountsWithinEnrollment(array $enrollmentData, array $ediData): bool
    {
        foreach (['post_primaire', 'secondaire'] as $schoolLevelGroup) {
            $enrollmentByKey = [];
            foreach ($enrollmentData[$schoolLevelGroup] as $enrollmentRow) {
                $key = self::secondaryEnrollmentKey($schoolLevelGroup, $enrollmentRow);
                if ($key !== null) {
                    $enrollmentByKey[$key] = $enrollmentRow;
                }
            }

            foreach ($ediData[$schoolLevelGroup] as $ediRow) {
                $key = self::secondaryEnrollmentKey($schoolLevelGroup, $ediRow);
                if ($key === null || ! isset($enrollmentByKey[$key])) {
                    return false;
                }

                foreach (['filles', 'garcons'] as $gender) {
                    if ((int) $ediRow[$gender] > (int) $enrollmentByKey[$key][$gender]) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function secondaryEnrollmentKey(string $schoolLevelGroup, array $row): ?string
    {
        $level = $row['niveau'] ?? null;
        if (! is_string($level)) {
            return null;
        }

        if ($schoolLevelGroup === 'post_primaire') {
            return $level;
        }

        $series = $row['serie'] ?? null;

        return is_string($series) ? $level.'|'.$series : null;
    }

    /**
     * @param  array<string, mixed>  $level
     */
    private static function hasValidStudentCounts(array $level): bool
    {
        foreach (['nombre_classes', 'filles', 'garcons'] as $key) {
            if (! array_key_exists($key, $level) || ! self::isNonNegativeInteger($level[$key])) {
                return false;
            }
        }

        return ((int) $level['filles'] + (int) $level['garcons']) === 0
            || (int) $level['nombre_classes'] > 0;
    }

    private static function isValidSecondarySeries(mixed $grade, mixed $series): bool
    {
        if (! is_string($grade) || ! is_string($series)) {
            return false;
        }

        $allowedSeries = match ($grade) {
            '2nde' => ['A', 'A_prime', 'C', 'C_prime'],
            '1ere' => ['A', 'A_prime', 'C', 'D', 'D_prime'],
            'bac_pro' => ['1', '2'],
            'tle' => ['A', 'C', 'D'],
            default => [],
        };

        return in_array($series, $allowedSeries, true);
    }

    private static function isNonNegativeInteger(mixed $value): bool
    {
        if (is_int($value)) {
            return $value >= 0;
        }

        return is_string($value) && preg_match('/^\d+$/', $value) === 1;
    }

    /**
     * @param  array<string, mixed>  $examResults
     */
    private static function hasValidExamResults(array $examResults): bool
    {
        if (
            array_diff(array_keys($examResults), ['examens']) !== []
            || ! isset($examResults['examens'])
            || ! is_array($examResults['examens'])
            || $examResults['examens'] === []
        ) {
            return false;
        }

        $seenExams = [];
        foreach ($examResults['examens'] as $examResult) {
            if (
                ! is_array($examResult)
                || array_diff(array_keys($examResult), ['examen', 'presentes', 'admis']) !== []
                || ! is_string($examResult['examen'] ?? null)
                || trim($examResult['examen']) === ''
            ) {
                return false;
            }

            $examKey = mb_strtolower(trim($examResult['examen']));
            if (isset($seenExams[$examKey])) {
                return false;
            }
            $seenExams[$examKey] = true;

            foreach (['presentes', 'admis'] as $countType) {
                $counts = $examResult[$countType] ?? null;

                if (
                    ! is_array($counts)
                    || array_diff(array_keys($counts), ['filles', 'garcons']) !== []
                    || ! array_key_exists('filles', $counts)
                    || ! array_key_exists('garcons', $counts)
                ) {
                    return false;
                }

                foreach ($counts as $count) {
                    if (! self::isNonNegativeInteger($count)) {
                        return false;
                    }
                }
            }

            foreach (['filles', 'garcons'] as $gender) {
                if (
                    (int) $examResult['admis'][$gender] > (int) $examResult['presentes'][$gender]
                ) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $contestResults
     */
    private static function hasValidContestResults(array $contestResults): bool
    {
        if (
            array_diff(array_keys($contestResults), ['concours']) !== []
            || ! isset($contestResults['concours'])
            || ! is_array($contestResults['concours'])
            || ! array_is_list($contestResults['concours'])
            || count($contestResults['concours']) !== count(self::CONCOURS)
        ) {
            return false;
        }

        $seenContests = [];

        foreach ($contestResults['concours'] as $contestResult) {
            if (
                ! is_array($contestResult)
                || array_diff(array_keys($contestResult), ['concours', 'inscrits', 'presents', 'admis']) !== []
                || ! in_array($contestResult['concours'] ?? null, self::CONCOURS, true)
                || isset($seenContests[$contestResult['concours']])
            ) {
                return false;
            }

            $seenContests[$contestResult['concours']] = true;

            foreach (['inscrits', 'presents', 'admis'] as $countType) {
                $counts = $contestResult[$countType] ?? null;

                if (
                    ! is_array($counts)
                    || array_diff(array_keys($counts), ['filles', 'garcons']) !== []
                    || ! array_key_exists('filles', $counts)
                    || ! array_key_exists('garcons', $counts)
                ) {
                    return false;
                }

                foreach ($counts as $count) {
                    if (! self::isNonNegativeInteger($count)) {
                        return false;
                    }
                }
            }

            foreach (['filles', 'garcons'] as $gender) {
                if (
                    (int) $contestResult['presents'][$gender] > (int) $contestResult['inscrits'][$gender]
                    || (int) $contestResult['admis'][$gender] > (int) $contestResult['presents'][$gender]
                ) {
                    return false;
                }
            }
        }

        return count($seenContests) === count(self::CONCOURS);
    }

    /**
     * @param  array<string, mixed>  $teachingStaff
     */
    private static function hasValidTeachingStaffData(array $teachingStaff): bool
    {
        $categories = ['public', 'prive'];

        if (
            array_diff(array_keys($teachingStaff), $categories) !== []
            || array_diff($categories, array_keys($teachingStaff)) !== []
        ) {
            return false;
        }

        foreach ($categories as $category) {
            if (! is_array($teachingStaff[$category]) || ! array_is_list($teachingStaff[$category])) {
                return false;
            }

            $disciplines = [];

            foreach ($teachingStaff[$category] as $staffRow) {
                $discipline = is_array($staffRow) ? ($staffRow['discipline'] ?? null) : null;

                if (
                    ! is_array($staffRow)
                    || array_diff(
                        array_keys($staffRow),
                        ['discipline', 'permanents', 'non_permanents', 'vacataires', 'postes_a_pourvoir'],
                    ) !== []
                    || ! is_string($discipline)
                    || trim($discipline) === ''
                    || mb_strlen($discipline) > 100
                ) {
                    return false;
                }

                $disciplineKey = mb_strtolower(trim($discipline));

                if (isset($disciplines[$disciplineKey])) {
                    return false;
                }

                $disciplines[$disciplineKey] = true;

                foreach (['permanents', 'non_permanents', 'vacataires'] as $employmentStatus) {
                    $counts = $staffRow[$employmentStatus] ?? null;

                    if (
                        ! is_array($counts)
                        || array_diff(array_keys($counts), ['femmes', 'hommes']) !== []
                        || ! array_key_exists('femmes', $counts)
                        || ! array_key_exists('hommes', $counts)
                        || ! self::isNonNegativeInteger($counts['femmes'])
                        || ! self::isNonNegativeInteger($counts['hommes'])
                    ) {
                        return false;
                    }
                }

                if (! self::isNonNegativeInteger($staffRow['postes_a_pourvoir'] ?? null)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $managementStaff
     */
    private static function hasValidManagementStaffData(array $managementStaff): bool
    {
        $categories = ['public', 'prive'];

        if (
            array_diff(array_keys($managementStaff), $categories) !== []
            || array_diff($categories, array_keys($managementStaff)) !== []
        ) {
            return false;
        }

        foreach ($categories as $category) {
            if (! is_array($managementStaff[$category]) || ! array_is_list($managementStaff[$category])) {
                return false;
            }

            foreach ($managementStaff[$category] as $staffMember) {
                if (
                    ! is_array($staffMember)
                    || array_diff(
                        array_keys($staffMember),
                        ['fonction', 'nom_complet', 'sexe', 'titre_capacite', 'disciplines_enseignees', 'observations'],
                    ) !== []
                    || ! self::isNonEmptyString($staffMember['fonction'] ?? null, 100)
                    || ! self::isNonEmptyString($staffMember['nom_complet'] ?? null, 200)
                    || ! in_array($staffMember['sexe'] ?? null, ['femme', 'homme'], true)
                    || ! self::isNonEmptyString($staffMember['titre_capacite'] ?? null, 150)
                ) {
                    return false;
                }

                if (array_key_exists('disciplines_enseignees', $staffMember)) {
                    if (
                        ! is_array($staffMember['disciplines_enseignees'])
                        || ! array_is_list($staffMember['disciplines_enseignees'])
                    ) {
                        return false;
                    }

                    foreach ($staffMember['disciplines_enseignees'] as $discipline) {
                        if (! self::isNonEmptyString($discipline, 100)) {
                            return false;
                        }
                    }
                }

                $observations = $staffMember['observations'] ?? null;

                if ($observations !== null && (! is_string($observations) || mb_strlen($observations) > 1000)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $administrationStaff
     */
    private static function hasValidAdministrationStaffData(array $administrationStaff): bool
    {
        $statusesByCategory = [
            'public' => self::PUBLIC_ADMINISTRATION_STATUSES,
            'prive' => self::PRIVATE_ADMINISTRATION_STATUSES,
        ];

        if (
            array_diff(array_keys($administrationStaff), array_keys($statusesByCategory)) !== []
            || array_diff(array_keys($statusesByCategory), array_keys($administrationStaff)) !== []
        ) {
            return false;
        }

        foreach ($statusesByCategory as $category => $statuses) {
            $staffRows = $administrationStaff[$category];

            if (! is_array($staffRows) || ! array_is_list($staffRows)) {
                return false;
            }

            $functions = [];

            foreach ($staffRows as $staffRow) {
                $function = is_array($staffRow) ? ($staffRow['fonction'] ?? null) : null;

                if (
                    ! is_array($staffRow)
                    || array_diff(array_keys($staffRow), ['fonction', ...$statuses, 'postes_a_pourvoir']) !== []
                    || ! is_string($function)
                    || ! self::isNonEmptyString($function, 100)
                    || ! self::isNonNegativeInteger($staffRow['postes_a_pourvoir'] ?? null)
                ) {
                    return false;
                }

                $functionKey = mb_strtolower(trim($function));

                if (isset($functions[$functionKey])) {
                    return false;
                }

                $functions[$functionKey] = true;

                foreach ($statuses as $status) {
                    $counts = $staffRow[$status] ?? null;

                    if (
                        ! is_array($counts)
                        || array_diff(array_keys($counts), ['femmes', 'hommes']) !== []
                        || ! array_key_exists('femmes', $counts)
                        || ! array_key_exists('hommes', $counts)
                        || ! self::isNonNegativeInteger($counts['femmes'])
                        || ! self::isNonNegativeInteger($counts['hommes'])
                    ) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $specificStaff
     */
    private static function hasValidSpecificStaffData(array $specificStaff): bool
    {
        $categories = ['public', 'prive'];

        if (
            array_diff(array_keys($specificStaff), $categories) !== []
            || array_diff($categories, array_keys($specificStaff)) !== []
        ) {
            return false;
        }

        foreach ($categories as $category) {
            $staffCounts = $specificStaff[$category];

            if (
                ! is_array($staffCounts)
                || array_diff(array_keys($staffCounts), self::SPECIFIC_STAFF_CATEGORIES) !== []
                || array_diff(self::SPECIFIC_STAFF_CATEGORIES, array_keys($staffCounts)) !== []
            ) {
                return false;
            }

            foreach (self::SPECIFIC_STAFF_CATEGORIES as $staffCategory) {
                $counts = $staffCounts[$staffCategory];

                if (
                    ! is_array($counts)
                    || array_diff(array_keys($counts), ['femmes', 'hommes']) !== []
                    || ! array_key_exists('femmes', $counts)
                    || ! array_key_exists('hommes', $counts)
                    || ! self::isNonNegativeInteger($counts['femmes'])
                    || ! self::isNonNegativeInteger($counts['hommes'])
                ) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $supportStaff
     */
    private static function hasValidSupportStaffData(array $supportStaff): bool
    {
        $categories = ['public', 'prive'];

        if (
            array_diff(array_keys($supportStaff), $categories) !== []
            || array_diff($categories, array_keys($supportStaff)) !== []
        ) {
            return false;
        }

        foreach ($categories as $category) {
            $employmentRows = $supportStaff[$category];

            if (
                ! is_array($employmentRows)
                || array_diff(array_keys($employmentRows), self::SUPPORT_STAFF_STATUSES) !== []
                || array_diff(self::SUPPORT_STAFF_STATUSES, array_keys($employmentRows)) !== []
            ) {
                return false;
            }

            foreach (self::SUPPORT_STAFF_STATUSES as $status) {
                $jobCounts = $employmentRows[$status];

                if (
                    ! is_array($jobCounts)
                    || array_diff(array_keys($jobCounts), [...self::SUPPORT_STAFF_JOBS, 'autres']) !== []
                    || array_diff([...self::SUPPORT_STAFF_JOBS, 'autres'], array_keys($jobCounts)) !== []
                ) {
                    return false;
                }

                foreach (self::SUPPORT_STAFF_JOBS as $job) {
                    $counts = $jobCounts[$job];

                    if (! self::hasValidGenderCounts($counts)) {
                        return false;
                    }
                }

                $otherJobs = $jobCounts['autres'];

                if (! is_array($otherJobs) || ! array_is_list($otherJobs)) {
                    return false;
                }

                $otherJobNames = [];

                foreach ($otherJobs as $otherJob) {
                    $designation = is_array($otherJob) ? ($otherJob['designation'] ?? null) : null;

                    if (
                        ! is_array($otherJob)
                        || array_diff(array_keys($otherJob), ['designation', 'femmes', 'hommes']) !== []
                        || ! is_string($designation)
                        || ! self::isNonEmptyString($designation, 100)
                        || ! self::isNonNegativeInteger($otherJob['femmes'] ?? null)
                        || ! self::isNonNegativeInteger($otherJob['hommes'] ?? null)
                    ) {
                        return false;
                    }

                    $designationKey = mb_strtolower(trim($designation));

                    if (isset($otherJobNames[$designationKey])) {
                        return false;
                    }

                    $otherJobNames[$designationKey] = true;
                }
            }
        }

        return true;
    }

    private static function hasValidGenderCounts(mixed $counts): bool
    {
        return is_array($counts)
            && array_diff(array_keys($counts), ['femmes', 'hommes']) === []
            && array_key_exists('femmes', $counts)
            && array_key_exists('hommes', $counts)
            && self::isNonNegativeInteger($counts['femmes'])
            && self::isNonNegativeInteger($counts['hommes']);
    }

    /**
     * @param  array<string, mixed>  $activitySection
     * @param  array<int, string>  $requiredActivities
     */
    private static function hasValidActivitySection(array $activitySection, array $requiredActivities): bool
    {
        if (
            array_diff(array_keys($activitySection), ['activites', 'autres']) !== []
            || ! array_key_exists('activites', $activitySection)
            || ! array_key_exists('autres', $activitySection)
            || ! is_array($activitySection['activites'])
            || ! is_array($activitySection['autres'])
            || array_diff(array_keys($activitySection['activites']), $requiredActivities) !== []
            || array_diff($requiredActivities, array_keys($activitySection['activites'])) !== []
            || ! array_is_list($activitySection['autres'])
        ) {
            return false;
        }

        foreach ($requiredActivities as $activityKey) {
            if (! self::hasValidActivityEntry($activitySection['activites'][$activityKey])) {
                return false;
            }
        }

        $otherActivityNames = [];

        foreach ($activitySection['autres'] as $otherActivity) {
            $activityName = is_array($otherActivity) ? ($otherActivity['activite'] ?? null) : null;

            if (
                ! is_array($otherActivity)
                || array_diff(array_keys($otherActivity), ['activite', 'realisee', 'date_periode', 'observations']) !== []
                || ! is_string($activityName)
                || ! self::isNonEmptyString($activityName, 200)
                || ! self::hasValidActivityEntry($otherActivity, true)
            ) {
                return false;
            }

            $activityNameKey = mb_strtolower(trim($activityName));

            if (isset($otherActivityNames[$activityNameKey])) {
                return false;
            }

            $otherActivityNames[$activityNameKey] = true;
        }

        return true;
    }

    private static function hasValidActivityEntry(mixed $activity, bool $hasName = false): bool
    {
        $allowedKeys = ['realisee', 'date_periode', 'observations'];

        if ($hasName) {
            $allowedKeys[] = 'activite';
        }

        if (
            ! is_array($activity)
            || array_diff(array_keys($activity), $allowedKeys) !== []
            || ! array_key_exists('realisee', $activity)
            || ! self::isBooleanValue($activity['realisee'])
        ) {
            return false;
        }

        $datePeriod = $activity['date_periode'] ?? null;
        $observations = $activity['observations'] ?? null;

        if (
            ($datePeriod !== null && (! is_string($datePeriod) || mb_strlen($datePeriod) > 100))
            || ($observations !== null && (! is_string($observations) || mb_strlen($observations) > 1000))
        ) {
            return false;
        }

        $wasRealized = in_array($activity['realisee'], [true, 1, '1'], true);

        return $wasRealized
            ? self::isNonEmptyString($datePeriod, 100)
            : self::isNonEmptyString($observations, 1000);
    }

    /**
     * @param  array<string, mixed>  $organization
     */
    private static function hasValidEstablishmentOrganization(array $organization): bool
    {
        $allowedKeys = ['devise', 'charte', 'reglement_interieur_specifique', 'projet_etablissement'];

        if (
            array_diff(array_keys($organization), $allowedKeys) !== []
            || array_diff($allowedKeys, array_keys($organization)) !== []
        ) {
            return false;
        }

        $motto = $organization['devise'];

        if (
            ! is_array($motto)
            || array_diff(array_keys($motto), ['existe', 'texte']) !== []
            || ! array_key_exists('existe', $motto)
            || ! array_key_exists('texte', $motto)
            || ! self::isBooleanValue($motto['existe'])
        ) {
            return false;
        }

        $hasMotto = in_array($motto['existe'], [true, 1, '1'], true);

        if ($hasMotto) {
            if (! self::isNonEmptyString($motto['texte'], 255)) {
                return false;
            }
        } elseif ($motto['texte'] !== null && (! is_string($motto['texte']) || trim($motto['texte']) !== '')) {
            return false;
        }

        foreach (['charte', 'reglement_interieur_specifique', 'projet_etablissement'] as $key) {
            if (! self::isBooleanValue($organization[$key])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<int|string, mixed>  $partnerships
     */
    private static function hasValidPartnerships(array $partnerships): bool
    {
        if (! array_is_list($partnerships)) {
            return false;
        }

        $requiredFields = [
            'type' => 100,
            'denomination' => 200,
            'domaines_action' => 500,
            'date_mise_en_oeuvre' => 100,
            'responsable' => 200,
            'contact' => 100,
        ];

        foreach ($partnerships as $partnership) {
            if (
                ! is_array($partnership)
                || array_diff(array_keys($partnership), array_keys($requiredFields)) !== []
                || array_diff(array_keys($requiredFields), array_keys($partnership)) !== []
            ) {
                return false;
            }

            foreach ($requiredFields as $field => $maximumLength) {
                if (! self::isNonEmptyString($partnership[$field], $maximumLength)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $difficulties
     */
    private static function hasValidDifficulties(array $difficulties): bool
    {
        if (
            array_diff(array_keys($difficulties), ['domaines', 'autres']) !== []
            || ! array_key_exists('domaines', $difficulties)
            || ! array_key_exists('autres', $difficulties)
            || ! is_array($difficulties['domaines'])
            || ! is_array($difficulties['autres'])
            || array_diff(array_keys($difficulties['domaines']), self::DIFFICULTY_DOMAINS) !== []
            || array_diff(self::DIFFICULTY_DOMAINS, array_keys($difficulties['domaines'])) !== []
            || ! array_is_list($difficulties['autres'])
        ) {
            return false;
        }

        foreach (self::DIFFICULTY_DOMAINS as $domain) {
            if (! self::hasValidDifficultyEntry($difficulties['domaines'][$domain])) {
                return false;
            }
        }

        $otherDomains = [];

        foreach ($difficulties['autres'] as $otherDomain) {
            $domainName = is_array($otherDomain) ? ($otherDomain['domaine'] ?? null) : null;

            if (
                ! is_array($otherDomain)
                || array_diff(array_keys($otherDomain), ['domaine', 'difficultes', 'solutions_envisagees']) !== []
                || ! is_string($domainName)
                || ! self::isNonEmptyString($domainName, 200)
                || ! self::hasValidDifficultyEntry($otherDomain)
            ) {
                return false;
            }

            $domainNameKey = mb_strtolower(trim($domainName));

            if (isset($otherDomains[$domainNameKey])) {
                return false;
            }

            $otherDomains[$domainNameKey] = true;
        }

        return true;
    }

    private static function hasValidDifficultyEntry(mixed $entry): bool
    {
        return is_array($entry)
            && array_diff(array_keys($entry), ['difficultes', 'solutions_envisagees', 'domaine']) === []
            && array_key_exists('difficultes', $entry)
            && array_key_exists('solutions_envisagees', $entry)
            && self::isNullableText($entry['difficultes'], 5000)
            && self::isNullableText($entry['solutions_envisagees'], 5000);
    }

    private static function isNullableText(mixed $value, int $maximumLength): bool
    {
        return $value === null || (is_string($value) && mb_strlen($value) <= $maximumLength);
    }

    /**
     * @param  array<string, mixed>  $vocationalEnrollment
     */
    private static function hasValidVocationalEnrollment(array $vocationalEnrollment): bool
    {
        if (
            array_diff(array_keys($vocationalEnrollment), ['metiers']) !== []
            || ! isset($vocationalEnrollment['metiers'])
            || ! is_array($vocationalEnrollment['metiers'])
            || ! array_is_list($vocationalEnrollment['metiers'])
        ) {
            return false;
        }

        $trades = [];

        foreach ($vocationalEnrollment['metiers'] as $tradeRow) {
            $tradeName = is_array($tradeRow) ? ($tradeRow['metier'] ?? null) : null;

            if (
                ! is_array($tradeRow)
                || array_diff(array_keys($tradeRow), ['metier', 'filles', 'garcons']) !== []
                || ! is_string($tradeName)
                || ! self::isNonEmptyString($tradeName, 150)
                || ! self::isNonNegativeInteger($tradeRow['filles'] ?? null)
                || ! self::isNonNegativeInteger($tradeRow['garcons'] ?? null)
            ) {
                return false;
            }

            $tradeKey = mb_strtolower(trim($tradeName));

            if (isset($trades[$tradeKey])) {
                return false;
            }

            $trades[$tradeKey] = true;
        }

        return true;
    }

    private static function isBooleanValue(mixed $value): bool
    {
        return in_array($value, [true, false, 0, 1, '0', '1'], true);
    }

    private static function isNonEmptyString(mixed $value, int $maximumLength): bool
    {
        return is_string($value)
            && trim($value) !== ''
            && mb_strlen($value) <= $maximumLength;
    }
}
