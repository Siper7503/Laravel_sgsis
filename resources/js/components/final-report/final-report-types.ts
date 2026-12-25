export type FinalReportStatus =
    | 'draft'
    | 'submitted_to_dgss'
    | 'returned_to_dse'
    | 'approved';

export type TemplateRow = {
    key: string;
    label: string;
};

export type FinalReportTemplate = {
    school_year: string;
    ceb_rows: TemplateRow[];
    secondary_rows: TemplateRow[];
    exam_rows: TemplateRow[];
    bep_rows: TemplateRow[];
};

export type NullableNumber = number | null;

export type PrimaryRow = {
    schools: NullableNumber;
    classes: NullableNumber;
    teachers: NullableNumber;
    boys: NullableNumber;
    girls: NullableNumber;
};

export type FacilityKey =
    | 'classrooms'
    | 'unused_classrooms'
    | 'offices'
    | 'stores'
    | 'housings'
    | 'libraries'
    | 'kitchens'
    | 'latrines'
    | 'cyber_classrooms';

export type FacilityCell = {
    public: NullableNumber;
    private: NullableNumber;
};

export type FacilityRow = Record<FacilityKey, FacilityCell>;

export type CepRow = {
    presented_f: NullableNumber;
    presented_g: NullableNumber;
    admitted_f: NullableNumber;
    admitted_g: NullableNumber;
};

export type ClassLevel =
    | '6e'
    | '5e'
    | '4e'
    | '3e'
    | '2nde_a'
    | '2nde_c'
    | '1ere_a'
    | '1ere_d'
    | 'tle_a'
    | 'tle_d';

export type FirstCycleLevel = '6e' | '5e' | '4e' | '3e';

export type SecondCycleLevel =
    | '2nde_a'
    | '2nde_c'
    | '1ere_a'
    | '1ere_d'
    | 'tle_a'
    | 'tle_d';

export type EnrollmentValue = {
    boys: NullableNumber;
    girls: NullableNumber;
};

export type FirstCycleRow = Record<FirstCycleLevel, EnrollmentValue>;

export type SecondCycleRow = Record<SecondCycleLevel, EnrollmentValue>;

export type StaffRow = {
    men: NullableNumber;
    women: NullableNumber;
};

export type ExamRow = {
    presented_boys: NullableNumber;
    presented_girls: NullableNumber;
    admitted_boys: NullableNumber;
    admitted_girls: NullableNumber;
};

export type SecondaryData = {
    classes_open: Record<string, Record<ClassLevel, NullableNumber>>;
    first_cycle_enrollment: Record<string, FirstCycleRow>;
    second_cycle_enrollment: Record<string, SecondCycleRow>;
    teaching_staff: Record<string, StaffRow>;
    end_of_year_exams: Record<string, ExamRow>;
    bep: Record<string, ExamRow>;
};

export type FinalReportData = {
    primary_public: Record<string, PrimaryRow>;
    primary_private: Record<string, PrimaryRow>;
    building_facilities: Record<string, FacilityRow>;
    cep_with_free: Record<string, CepRow>;
    cep_without_free: Record<string, CepRow>;
    cep_with_free_province_rate: NullableNumber;
    cep_without_free_province_rate: NullableNumber;
    secondary: SecondaryData;
};

export type FinalReportEvent = {
    id: number;
    action: string;
    from_status: FinalReportStatus | null;
    to_status: FinalReportStatus;
    comment: string | null;
    created_at: string;
    actor: {
        id: number;
        name: string;
    };
};

export type FinalReport = {
    id: number;
    school_year: string;
    status: FinalReportStatus;
    form_version: number;
    data: Record<string, unknown>;
    submitted_at: string | null;
    created_at: string;
    updated_at: string;
    creator: {
        id: number;
        name: string;
    };
    events: FinalReportEvent[];
};

export const statusLabels: Record<FinalReportStatus, string> = {
    draft: 'Brouillon DSE',
    submitted_to_dgss: 'Transmis à la DGSS',
    returned_to_dse: 'Retourné à la DSE pour correction',
    approved: 'Approuvé par la DGSS',
};

export const primaryFieldColumns: Array<{
    key: keyof PrimaryRow;
    label: string;
}> = [
    { key: 'schools', label: "Nbre d'écoles" },
    { key: 'classes', label: 'Nbre de classes' },
    { key: 'teachers', label: 'Nbre d’enseignants en classe' },
    { key: 'boys', label: 'Garçons' },
    { key: 'girls', label: 'Filles' },
];

export const facilityColumns: Array<{
    key: FacilityKey;
    label: string;
}> = [
    { key: 'classrooms', label: 'Salle de classe' },
    { key: 'unused_classrooms', label: 'Salle non utilisée' },
    { key: 'offices', label: 'Bureau' },
    { key: 'stores', label: 'Magasin' },
    { key: 'housings', label: 'Logement' },
    { key: 'libraries', label: 'Bibliothèque' },
    { key: 'kitchens', label: 'Cuisine / Cantine' },
    { key: 'latrines', label: 'Latrines' },
    { key: 'cyber_classrooms', label: 'Cyber-classe' },
];

export const classLevelColumns: Array<{
    key: ClassLevel;
    label: string;
}> = [
    { key: '6e', label: '6e' },
    { key: '5e', label: '5e' },
    { key: '4e', label: '4e' },
    { key: '3e', label: '3e' },
    { key: '2nde_a', label: '2nde A' },
    { key: '2nde_c', label: '2nde C' },
    { key: '1ere_a', label: '1ère A' },
    { key: '1ere_d', label: '1ère D' },
    { key: 'tle_a', label: 'Tle A' },
    { key: 'tle_d', label: 'Tle D' },
];

export const firstCycleColumns: Array<{
    key: FirstCycleLevel;
    label: string;
}> = classLevelColumns.slice(0, 4) as Array<{
    key: FirstCycleLevel;
    label: string;
}>;

export const secondCycleColumns: Array<{
    key: SecondCycleLevel;
    label: string;
}> = classLevelColumns.slice(4) as Array<{
    key: SecondCycleLevel;
    label: string;
}>;

const numberFormatter = new Intl.NumberFormat('fr-FR');

export function formatNumber(value: NullableNumber | undefined): string {
    if (value === null || value === undefined) {
        return '—';
    }

    return numberFormatter.format(value);
}

export function sumNullable(
    values: Array<NullableNumber | undefined>,
): number {
    return values.reduce<number>(
        (total, value) => total + (value ?? 0),
        0,
    );
}

export function sumOrDash(
    values: Array<NullableNumber | undefined>,
): NullableNumber {
    return values.some((value) => value !== null && value !== undefined)
        ? sumNullable(values)
        : null;
}

export function sumIfComplete(
    values: Array<NullableNumber | undefined>,
): NullableNumber {
    return values.every((value) => value !== null && value !== undefined)
        ? sumNullable(values)
        : null;
}

export function combined(
    first: NullableNumber | undefined,
    second: NullableNumber | undefined,
): NullableNumber {
    if (
        first === null ||
        first === undefined ||
        second === null ||
        second === undefined
    ) {
        return null;
    }

    return first + second;
}

export function formatRate(
    numerator: NullableNumber | undefined,
    denominator: NullableNumber | undefined,
): string {
    if (
        numerator === null ||
        numerator === undefined ||
        denominator === null ||
        denominator === undefined
    ) {
        return '—';
    }

    if (denominator === 0) {
        return numerator === 0 ? '0,00 %' : '—';
    }

    return `${((numerator / denominator) * 100).toFixed(2).replace('.', ',')} %`;
}

function emptyPrimaryRow(): PrimaryRow {
    return { schools: null, classes: null, teachers: null, boys: null, girls: null };
}

function emptyFacilityRow(): FacilityRow {
    return {
        classrooms: { public: null, private: null },
        unused_classrooms: { public: null, private: null },
        offices: { public: null, private: null },
        stores: { public: null, private: null },
        housings: { public: null, private: null },
        libraries: { public: null, private: null },
        kitchens: { public: null, private: null },
        latrines: { public: null, private: null },
        cyber_classrooms: { public: null, private: null },
    };
}

function emptyCepRow(): CepRow {
    return {
        presented_f: null,
        presented_g: null,
        admitted_f: null,
        admitted_g: null,
    };
}

function emptyClassRow(): Record<ClassLevel, NullableNumber> {
    return {
        '6e': null,
        '5e': null,
        '4e': null,
        '3e': null,
        '2nde_a': null,
        '2nde_c': null,
        '1ere_a': null,
        '1ere_d': null,
        'tle_a': null,
        'tle_d': null,
    };
}

function emptyFirstCycleRow(): FirstCycleRow {
    return {
        '6e': { boys: null, girls: null },
        '5e': { boys: null, girls: null },
        '4e': { boys: null, girls: null },
        '3e': { boys: null, girls: null },
    };
}

function emptySecondCycleRow(): SecondCycleRow {
    return {
        '2nde_a': { boys: null, girls: null },
        '2nde_c': { boys: null, girls: null },
        '1ere_a': { boys: null, girls: null },
        '1ere_d': { boys: null, girls: null },
        'tle_a': { boys: null, girls: null },
        'tle_d': { boys: null, girls: null },
    };
}

function emptyStaffRow(): StaffRow {
    return { men: null, women: null };
}

function emptyExamRow(): ExamRow {
    return {
        presented_boys: null,
        presented_girls: null,
        admitted_boys: null,
        admitted_girls: null,
    };
}

export function createEmptyFinalReportData(
    template: FinalReportTemplate,
): FinalReportData {
    return {
        primary_public: Object.fromEntries(
            template.ceb_rows.map((row) => [row.key, emptyPrimaryRow()]),
        ),
        primary_private: Object.fromEntries(
            template.ceb_rows.map((row) => [row.key, emptyPrimaryRow()]),
        ),
        building_facilities: Object.fromEntries(
            template.ceb_rows.map((row) => [row.key, emptyFacilityRow()]),
        ),
        cep_with_free: Object.fromEntries(
            template.ceb_rows.map((row) => [row.key, emptyCepRow()]),
        ),
        cep_without_free: Object.fromEntries(
            template.ceb_rows.map((row) => [row.key, emptyCepRow()]),
        ),
        cep_with_free_province_rate: null,
        cep_without_free_province_rate: null,
        secondary: {
            classes_open: Object.fromEntries(
                template.secondary_rows.map((row) => [row.key, emptyClassRow()]),
            ),
            first_cycle_enrollment: Object.fromEntries(
                template.secondary_rows.map((row) => [
                    row.key,
                    emptyFirstCycleRow(),
                ]),
            ),
            second_cycle_enrollment: Object.fromEntries(
                template.secondary_rows.map((row) => [
                    row.key,
                    emptySecondCycleRow(),
                ]),
            ),
            teaching_staff: Object.fromEntries(
                template.secondary_rows.map((row) => [row.key, emptyStaffRow()]),
            ),
            end_of_year_exams: Object.fromEntries(
                template.exam_rows.map((row) => [row.key, emptyExamRow()]),
            ),
            bep: Object.fromEntries(
                template.bep_rows.map((row) => [row.key, emptyExamRow()]),
            ),
        },
    };
}

function numberOrNull(value: unknown): NullableNumber {
    if (typeof value === 'number' && Number.isFinite(value)) {
        return value;
    }

    return null;
}

function mergeRecord<T extends Record<string, unknown>>(
    base: T,
    incoming: unknown,
): T {
    if (!incoming || typeof incoming !== 'object' || Array.isArray(incoming)) {
        return base;
    }

    return { ...base, ...(incoming as Partial<T>) };
}

export function hydrateFinalReportData(
    template: FinalReportTemplate,
    saved: Record<string, unknown> | null | undefined,
): FinalReportData {
    const data = createEmptyFinalReportData(template);

    if (!saved) {
        return data;
    }

    const savedPrimaryPublic = (saved.primary_public ?? {}) as Record<
        string,
        Partial<PrimaryRow>
    >;
    const savedPrimaryPrivate = (saved.primary_private ?? {}) as Record<
        string,
        Partial<PrimaryRow>
    >;
    const savedFacilities = (saved.building_facilities ?? {}) as Record<
        string,
        Partial<Record<FacilityKey, Partial<FacilityCell>>>
    >;
    const savedCepWithFree = (saved.cep_with_free ?? {}) as Record<
        string,
        Partial<CepRow>
    >;
    const savedCepWithoutFree = (saved.cep_without_free ?? {}) as Record<
        string,
        Partial<CepRow>
    >;
    const savedSecondary = (saved.secondary ?? {}) as Partial<SecondaryData>;

    for (const row of template.ceb_rows) {
        data.primary_public[row.key] = mergeRecord(
            data.primary_public[row.key],
            savedPrimaryPublic[row.key],
        );
        data.primary_private[row.key] = mergeRecord(
            data.primary_private[row.key],
            savedPrimaryPrivate[row.key],
        );
        data.cep_with_free[row.key] = mergeRecord(
            data.cep_with_free[row.key],
            savedCepWithFree[row.key],
        );
        data.cep_without_free[row.key] = mergeRecord(
            data.cep_without_free[row.key],
            savedCepWithoutFree[row.key],
        );

        for (const facility of facilityColumns) {
            data.building_facilities[row.key][facility.key] = mergeRecord(
                data.building_facilities[row.key][facility.key],
                savedFacilities[row.key]?.[facility.key],
            );
        }
    }

    for (const row of template.secondary_rows) {
        data.secondary.classes_open[row.key] = mergeRecord(
            data.secondary.classes_open[row.key],
            savedSecondary.classes_open?.[row.key],
        );
        data.secondary.first_cycle_enrollment[row.key] = mergeRecord(
            data.secondary.first_cycle_enrollment[row.key],
            savedSecondary.first_cycle_enrollment?.[row.key],
        );
        data.secondary.second_cycle_enrollment[row.key] = mergeRecord(
            data.secondary.second_cycle_enrollment[row.key],
            savedSecondary.second_cycle_enrollment?.[row.key],
        );
        data.secondary.teaching_staff[row.key] = mergeRecord(
            data.secondary.teaching_staff[row.key],
            savedSecondary.teaching_staff?.[row.key],
        );
    }

    for (const row of template.exam_rows) {
        data.secondary.end_of_year_exams[row.key] = mergeRecord(
            data.secondary.end_of_year_exams[row.key],
            savedSecondary.end_of_year_exams?.[row.key],
        );
    }

    for (const row of template.bep_rows) {
        data.secondary.bep[row.key] = mergeRecord(
            data.secondary.bep[row.key],
            savedSecondary.bep?.[row.key],
        );
    }

    data.cep_with_free_province_rate = numberOrNull(
        saved.cep_with_free_province_rate,
    );
    data.cep_without_free_province_rate = numberOrNull(
        saved.cep_without_free_province_rate,
    );

    return data;
}

function countMissingValue(value: NullableNumber | undefined): number {
    return value === null || value === undefined ? 1 : 0;
}

export function missingValueCount(
    data: FinalReportData,
    template: FinalReportTemplate,
): number {
    let missing = countMissingValue(data.cep_with_free_province_rate)
        + countMissingValue(data.cep_without_free_province_rate);

    for (const row of template.ceb_rows) {
        for (const field of primaryFieldColumns) {
            missing += countMissingValue(data.primary_public[row.key][field.key]);
            missing += countMissingValue(data.primary_private[row.key][field.key]);
        }

        for (const facility of facilityColumns) {
            missing += countMissingValue(
                data.building_facilities[row.key][facility.key].public,
            );
            missing += countMissingValue(
                data.building_facilities[row.key][facility.key].private,
            );
        }

        for (const field of [
            'presented_f',
            'presented_g',
            'admitted_f',
            'admitted_g',
        ] as const) {
            missing += countMissingValue(data.cep_with_free[row.key][field]);
            missing += countMissingValue(data.cep_without_free[row.key][field]);
        }
    }

    for (const row of template.secondary_rows) {
        for (const level of classLevelColumns) {
            missing += countMissingValue(
                data.secondary.classes_open[row.key][level.key],
            );
        }

        for (const level of firstCycleColumns) {
            missing += countMissingValue(
                data.secondary.first_cycle_enrollment[row.key][level.key].boys,
            );
            missing += countMissingValue(
                data.secondary.first_cycle_enrollment[row.key][level.key].girls,
            );
        }

        for (const level of secondCycleColumns) {
            missing += countMissingValue(
                data.secondary.second_cycle_enrollment[row.key][level.key].boys,
            );
            missing += countMissingValue(
                data.secondary.second_cycle_enrollment[row.key][level.key]
                    .girls,
            );
        }

        missing += countMissingValue(data.secondary.teaching_staff[row.key].men);
        missing += countMissingValue(
            data.secondary.teaching_staff[row.key].women,
        );
    }

    for (const row of template.exam_rows) {
        for (const field of [
            'presented_boys',
            'presented_girls',
            'admitted_boys',
            'admitted_girls',
        ] as const) {
            missing += countMissingValue(
                data.secondary.end_of_year_exams[row.key][field],
            );
        }
    }

    for (const row of template.bep_rows) {
        for (const field of [
            'presented_boys',
            'presented_girls',
            'admitted_boys',
            'admitted_girls',
        ] as const) {
            missing += countMissingValue(data.secondary.bep[row.key][field]);
        }
    }

    return missing;
}
