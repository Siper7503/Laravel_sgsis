<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 28px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #202124; }
        h1 { font-size: 17px; margin: 18px 0 4px; }
        h2 { font-size: 12px; margin: 18px 0 7px; padding-bottom: 4px; border-bottom: 1px solid #777; page-break-after: avoid; }
        h3 { font-size: 10px; margin: 10px 0 4px; page-break-after: avoid; }
        p { margin: 3px 0; }
        .header { text-align: center; margin-bottom: 16px; }
        .header-grid { width: 100%; border: 0; margin: 0; }
        .header-grid td { width: 50%; border: 0; text-align: center; font-weight: bold; }
        .meta { color: #444; margin: 10px 0 16px; text-align: center; }
        .report-table { width: 100%; border-collapse: collapse; margin: 5px 0 11px; }
        .report-table th, .report-table td { border: 1px solid #888; padding: 4px; text-align: left; vertical-align: top; }
        .report-table th { background: #e9edf2; }
        .sub-table { width: 100%; border-collapse: collapse; }
        .sub-table th, .sub-table td { border: 1px solid #bbb; padding: 2px; }
        .signature { margin-top: 24px; text-align: right; }
        .empty { color: #777; font-style: italic; }
    </style>
</head>
<body>
@php
    $sectionTitles = [
        'identification' => 'I. IDENTIFICATION',
        'localisation' => 'II. LOCALISATION',
        'informations_generales' => 'III. INFORMATIONS GENERALES SUR L’ETABLISSEMENT',
        'partenariats' => 'III.2. SITUATION DES RELATIONS DE PARTENARIAT',
        'organisation_etablissement' => 'III.3. ORGANISATION SPECIFIQUE DE L’ETABLISSEMENT',
        'effectifs_eleves' => 'III.4. NOMBRE DE CLASSES ET EFFECTIFS DES ELEVES',
        'affectations_etat' => 'III.5. EFFECTIFS DES ELEVES AFFECTES PAR L’ETAT',
        'effectifs_edi' => 'III.6. EFFECTIFS DES ELEVES DEPLACES INTERNES (EDI)',
        'eleves_metiers' => 'III.7. ELEVES INSCRITS AUX METIERS',
        'personnel_enseignant' => 'IV. PERSONNEL ENSEIGNANT DE L’ETABLISSEMENT',
        'personnel_direction' => 'V. PERSONNEL DE DIRECTION DE L’ETABLISSEMENT',
        'personnel_administration' => 'V. PERSONNEL D’ADMINISTRATION ET DE LA VIE SCOLAIRE',
        'personnels_specifiques' => 'VI. PERSONNELS SPECIFIQUES',
        'personnels_appui_soutien' => 'VII. PERSONNELS D’APPUI ET DE SOUTIEN',
        'preparation_rentree' => 'VIII. PREPARATION DE LA RENTREE SCOLAIRE',
        'deroulement_rentree' => 'VIII. DEROULEMENT DE LA RENTREE SCOLAIRE',
        'organes_gestion' => 'IX. ORGANES DE GESTION ET STRUCTURES STATUTAIRES',
        'organisation_pedagogique' => 'XII. ORGANISATION PEDAGOGIQUE',
        'fiches_professeurs' => 'XIII. FICHES D’IDENTIFICATION DES PROFESSEURS',
        'professeurs_principaux' => 'XIV. LISTE DES PROFESSEURS PRINCIPAUX',
        'matieres_specifiques' => 'XV. LISTE DES MATIERES SPECIFIQUES ENSEIGNEES',
        'cours_soir' => 'XVI. SITUATION DES COURS DU SOIR',
        'situation_financiere' => 'XVII. SITUATION FINANCIERE DE L’ETABLISSEMENT',
        'resultats_concours' => 'XVIII. RESULTATS AUX CONCOURS',
        'resultats_examens' => 'RESULTATS DES EXAMENS DE FIN D’ANNEE',
        'difficultes_solutions' => 'XIX. DIFFICULTES RENCONTREES ET SOLUTIONS ENVISAGEES',
    ];
    $fieldTitles = [
        'administrative_code' => 'Code administratif',
        'opening_act_reference' => 'Références de l’acte d’ouverture',
        'distance_to_authority_km' => 'Distance par rapport à la direction (km)',
        'postal_box' => 'Boîte postale', 'head_of_establishment' => 'Chef d’établissement / Directeur des études',
        'founder_name' => 'Nom et prénom du fondateur', 'date_mise_en_oeuvre' => 'Date de mise en œuvre',
        'domaines_action' => 'Domaines d’action', 'nombre_classes' => 'Nombre de classes',
        'classes_pedagogiques' => 'Nombre de classes', 'filles' => 'Filles', 'garcons' => 'Garçons',
        'salles_abri_precaire' => 'Salles sous abris précaires', 'salles_emprunt' => 'Salles d’emprunt',
        'salles_non_utilisees' => 'Salles de classes non utilisées', 'date_debut_effectif_cours' => 'Date de début effectif des cours',
        'heures_dues' => 'Nombre total d’heures dues', 'heures_assurees' => 'Nombre total d’heures assurées',
        'solutions_envisagees' => 'Solutions envisagées', 'postes_a_pourvoir' => 'Postes à pourvoir',
        'autres_charges' => 'Autres charges',
    ];
    $label = fn ($key) => $fieldTitles[$key] ?? str((string) $key)->replace('_', ' ')->headline();
    $statusLabels = [
        'draft' => 'Brouillon', 'submitted_to_dse' => 'Transmis à la DSE',
        'returned_to_agent' => 'À corriger par l’établissement', 'submitted_to_dgss' => 'Transmis à la DGSS',
        'returned_to_dse' => 'Retourné à la DSE', 'approved' => 'Validé',
    ];
@endphp
<div class="header">
    <table class="header-grid"><tr>
        <td>MINISTERE DE L’ENSEIGNEMENT SECONDAIRE<br>ET DE LA FORMATION PROFESSIONNELLE ET TECHNIQUE</td>
        <td>BURKINA FASO<br>La Patrie ou la Mort, nous Vaincrons</td>
    </tr></table>
    <p>REGION DE {{ data_get($report->data, 'localisation.region', '………………') }}</p>
    <p>DIRECTION PROVINCIALE / CIRCONSCRIPTION DE {{ data_get($report->data, 'localisation.province', '………………') }}</p>
    <p>ETABLISSEMENT : {{ $report->etablissement->nom }} — {{ $report->etablissement->code }}</p>
    <h1>RAPPORT DE {{ $report->report_type->value === 'rentree' ? 'RENTREE' : 'SORTIE' }}</h1>
    <strong>Enseignement {{ $report->etablissement->type->value === 'secondaire' ? 'général' : 'primaire' }}</strong>
    <p>Année scolaire : {{ $report->school_year }}</p>
</div>
<div class="meta">
    Statut : {{ $statusLabels[$report->status->value] ?? $report->status->value }}<br>
    Établissement : {{ $report->etablissement->nom }} · Code : {{ $report->etablissement->code }}<br>
    {{ $report->etablissement->type->value }} · Créé par {{ $report->creator->name }}
</div>

@foreach ($report->data as $section => $content)
    <h2>{{ $sectionTitles[$section] ?? $label($section) }}</h2>
    @if (is_array($content) && $content !== [])
        @include('exports.report-value', ['value' => $content, 'label' => $label])
    @else
        <p class="empty">Aucune donnée renseignée.</p>
    @endif
@endforeach

<div class="signature">
    Fait à ____________________, le ____ / ____ / ______<br><br>
    <strong>Le Proviseur / Directeur / Directeur des études</strong><br><br><br>
    Signature et cachet<br>
    Prénom(s) et NOM
</div>
</body>
</html>
