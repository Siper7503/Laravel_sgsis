<?php

namespace App;

final class FinalReportSections
{
    public const SCHOOL_YEAR = '2025-2026';

    /**
     * @var array<string, string>
     */
    public const CEB_ROWS = [
        'ouaga_1' => 'OUAGA 1',
        'ouaga_2' => 'OUAGA 2',
        'ouaga_3' => 'OUAGA 3',
        'ouaga_4' => 'OUAGA 4',
        'ouaga_5' => 'OUAGA 5',
        'ouaga_6' => 'OUAGA 6',
        'ouaga_7' => 'OUAGA 7',
        'ouaga_8' => 'OUAGA 8',
        'ouaga_9' => 'OUAGA 9',
        'ouaga_10' => 'OUAGA 10',
        'ouaga_11' => 'OUAGA 11',
        'ouaga_12' => 'OUAGA 12',
    ];

    /**
     * @var array<string, string>
     */
    public const SECONDARY_ROWS = [
        'arrondissement_6' => 'Arrondissement 6',
        'arrondissement_8' => 'Arrondissement 8',
        'arrondissement_9' => 'Arrondissement 9',
        'arrondissement_12' => 'Arrondissement 12',
        'badnogo' => 'Badnogo',
        'bambata' => 'Bambata',
        'bassinko' => 'Bassinko',
        'bendogo' => 'Bendogo',
        'bogodogo' => 'Bogodogo',
        'ceg_secteur_28_ex_bonam' => 'CEG du secteur 28 ex Bonam',
        'boulmiougou' => 'Boulmiougou',
        'de_sig_noghin' => 'De Sig-Noghin',
        'gounghin_sud' => 'Gounghin Sud',
        'joseph_hage_de_w' => 'Joseph Hage de W',
        'kamsonghin' => 'Kamsonghin',
        'katia_v_w_sakoula' => 'Katia V W Sakoula',
        'kilwin' => 'Kilwin',
        'koubri_namaegba' => 'Koubri Namaegba',
        'naba_piiga_de_d' => 'Naba Piiga de D',
        'nabitenga' => 'Nabitenga',
        'nagrin' => 'Nagrin',
        'nikolas_de_preux' => 'Nikolas De Preux',
        'nongr_massom' => 'Nongr-Massom',
        'ouidtenga' => 'Ouidtenga',
        'paspanga' => 'Paspanga',
        'rimvougre' => 'Rimvougré',
        'sig_noghin_1' => 'Sig-Noghin 1',
        'toukin' => 'Toukin',
        'venegre' => 'Vénégré',
        'widtoghin' => 'Widtoghin',
        'yagma' => 'Yagma',
    ];

    /**
     * @var array<string, string>
     */
    public const EXAM_ROWS = [
        'lycee_de_nabigtenga' => 'Lycée de Nabigtenga',
        'lycee_de_l_arrondissement_8' => 'Lycée de l\'Arrondissement 8',
        'ceg_municipal_gounghin_sud' => 'CEG municipal Gounghin Sud',
        'lycee_de_venegre' => 'Lycée de Vénégré',
        'lycee_municipal_naaba_piiga' => 'Lycée municipal Naaba Piiga',
        'lycee_nicolas_de_preux' => 'Lycée Nicolas de Preux',
        'lycee_de_badnoogho' => 'Lycée de Badnoogho',
        'lycee_de_bendogo' => 'Lycée de Bendogo',
        'lycee_de_kilwin' => 'Lycée de Kilwin',
        'lycee_de_nagrin' => 'Lycée de Nagrin',
        'lycee_de_sakoula' => 'Lycée de Sakoula',
        'ceg_de_bonam' => 'CEG de Bonam',
        'lycee_de_rimvougre' => 'Lycée de Rimvougré',
        'ceg_municipal_joseph_hage' => 'CEG municipal Joseph Hage',
        'lycee_de_kamsonghin' => 'Lycée de Kamsonghin',
        'lycee_de_nongr_massom' => 'Lycée de Nongr-Massom',
        'ceg_municipal_de_witoghin' => 'CEG municipal de Witoghin',
        'lycee_de_boulmiougou' => 'Lycée de Boulmiougou',
        'lycee_de_bassinko' => 'Lycée de Bassinko',
        'ceg_municipal_de_toukin' => 'CEG municipal de Toukin',
        'lycee_de_yagma' => 'Lycée de Yagma',
        'ceg_municipal_de_koubri_namanegba' => 'CEG municipal de Koubri Namanegba',
        'ceg_municipal_de_ouidtenga' => 'CEG municipal de Ouidtenga',
        'lycee_de_paspanga' => 'Lycée de Paspanga',
        'lycee_de_bambata' => 'Lycée de Bambata',
        'lycee_de_bogodogo' => 'Lycée de Bogodogo',
        'arrondissement_12' => 'Arrondissement 12',
        'lycee_de_sig_noghin_1' => 'Lycée de Sig-Noghin 1',
        'lycee_de_sig_noghin_2' => 'Lycée de Sig-Noghin 2',
        'lycee_de_l_arrondissement_9' => 'Lycée de l\'Arrondissement 9',
    ];

    /**
     * @var array<string, string>
     */
    public const BEP_ROWS = [
        'lycee_de_rimvougre' => 'Lycée de Rimvougré',
        'lycee_de_paspanga' => 'Lycée de Paspanga',
        'lycee_de_sakoula' => 'Lycée de Sakoula',
    ];

    /**
     * @var array<int, string>
     */
    public const PRIMARY_FIELDS = ['schools', 'classes', 'teachers', 'boys', 'girls'];

    /**
     * @var array<int, string>
     */
    public const FACILITY_KEYS = [
        'classrooms',
        'unused_classrooms',
        'offices',
        'stores',
        'housings',
        'libraries',
        'kitchens',
        'latrines',
        'cyber_classrooms',
    ];

    /**
     * @var array<int, string>
     */
    public const CEP_FIELDS = ['presented_f', 'presented_g', 'admitted_f', 'admitted_g'];

    /**
     * @var array<int, string>
     */
    public const CLASS_LEVELS = ['6e', '5e', '4e', '3e', '2nde_a', '2nde_c', '1ere_a', '1ere_d', 'tle_a', 'tle_d'];

    /**
     * @var array<int, string>
     */
    public const FIRST_CYCLE_LEVELS = ['6e', '5e', '4e', '3e'];

    /**
     * @var array<int, string>
     */
    public const SECOND_CYCLE_LEVELS = ['2nde_a', '2nde_c', '1ere_a', '1ere_d', 'tle_a', 'tle_d'];

    /**
     * @var array<int, string>
     */
    public const EXAM_FIELDS = ['presented_boys', 'presented_girls', 'admitted_boys', 'admitted_girls'];

    /**
     * @var array<int, string>
     */
    public const TOP_LEVEL_KEYS = [
        'primary_public',
        'primary_private',
        'building_facilities',
        'cep_with_free',
        'cep_without_free',
        'cep_with_free_province_rate',
        'cep_without_free_province_rate',
        'secondary',
    ];

    /**
     * @var array<int, string>
     */
    public const RATE_FIELDS = [
        'cep_with_free_province_rate',
        'cep_without_free_province_rate',
    ];

    /**
     * @return array{
     *     school_year: string,
     *     ceb_rows: array<int, array{key: string, label: string}>,
     *     secondary_rows: array<int, array{key: string, label: string}>,
     *     exam_rows: array<int, array{key: string, label: string}>,
     *     bep_rows: array<int, array{key: string, label: string}>
     * }
     */
    public static function template(): array
    {
        return [
            'school_year' => self::SCHOOL_YEAR,
            'ceb_rows' => self::rows(self::CEB_ROWS),
            'secondary_rows' => self::rows(self::SECONDARY_ROWS),
            'exam_rows' => self::rows(self::EXAM_ROWS),
            'bep_rows' => self::rows(self::BEP_ROWS),
        ];
    }

    /**
     * @param  array<string, string>  $rows
     * @return array<int, array{key: string, label: string}>
     */
    private static function rows(array $rows): array
    {
        $result = [];

        foreach ($rows as $key => $label) {
            $result[] = [
                'key' => $key,
                'label' => $label,
            ];
        }

        return $result;
    }
}
