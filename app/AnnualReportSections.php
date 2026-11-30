<?php

namespace App;

final class AnnualReportSections
{
    public const KEYS = [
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
        'difficultes_solutions',
    ];

    /**
     * @return array<int, string>
     */
    public static function keysForType(
        AnnualReportType $reportType,
        ?EtablissementType $etablissementType = null,
        ?string $etablissementStatus = null,
    ): array {
        return AnnualReportDataValidator::keysForType($reportType, $etablissementType, $etablissementStatus);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function draftValidationRules(
        AnnualReportType $reportType,
        ?EtablissementType $etablissementType = null,
        ?string $etablissementStatus = null,
    ): array {
        return AnnualReportDataValidator::draftValidationRules($reportType, $etablissementType, $etablissementStatus);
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
        return AnnualReportDataValidator::missing($data, $reportType, $etablissementType, $etablissementStatus);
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
        return AnnualReportDataValidator::hasValidStructure($data, $reportType, $etablissementType, $etablissementStatus);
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
        return AnnualReportDataValidator::submissionErrors($data, $reportType, $etablissementType, $etablissementStatus);
    }
}
