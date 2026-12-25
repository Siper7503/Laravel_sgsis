import type { ReactNode } from 'react';
import {
    ClassesTable,
    CepTable,
    ConsolidatedEnrollmentTable,
    EnrollmentCycleTable,
    ExamTable,
    FacilityTable,
    PrimarySummaryTable,
    PrimaryTable,
    StaffTable,
    type UpdateFinalReportData,
} from '@/components/final-report/final-report-tables';
import type {
    CepRow,
    ClassLevel,
    ExamRow,
    FacilityKey,
    FinalReportData,
    FinalReportTemplate,
    FirstCycleLevel,
    NullableNumber,
    PrimaryRow,
    SecondCycleLevel,
} from '@/components/final-report/final-report-types';
import {
    firstCycleColumns,
    secondCycleColumns,
} from '@/components/final-report/final-report-types';

const sectionLinks = [
    { id: 'ecoles-publiques', label: 'Écoles publiques' },
    { id: 'ecoles-privees', label: 'Écoles privées' },
    { id: 'synthese-primaire', label: 'Synthèse primaire' },
    { id: 'locaux', label: 'Locaux' },
    { id: 'cep-avec-libres', label: 'CEP avec candidats libres' },
    { id: 'cep-sans-libres', label: 'CEP sans candidats libres' },
    { id: 'secondaire-classes', label: 'Classes ouvertes' },
    { id: 'secondaire-premier-cycle', label: 'Premier cycle' },
    { id: 'secondaire-second-cycle', label: 'Second cycle' },
    { id: 'secondaire-total', label: 'Total effectifs' },
    { id: 'secondaire-personnel', label: 'Personnel enseignant' },
    { id: 'secondaire-examens', label: 'Examens de fin d’année' },
    { id: 'secondaire-bep', label: 'BEP' },
];

function ReportIdentity({ schoolYear }: { schoolYear: string }) {
    return (
        <header className="rounded-xl border border-border bg-card p-4 sm:p-6">
            <div className="grid gap-4 border-b border-border pb-5 text-center text-[11px] font-semibold uppercase leading-relaxed tracking-wide sm:grid-cols-[1fr_auto_1fr] sm:text-xs">
                <div className="space-y-1">
                    <p>Commune de Ouagadougou</p>
                    <p>Mairie</p>
                    <p>Secrétariat général</p>
                    <p>Direction générale des services sociaux</p>
                    <p>Direction des services de l’éducation</p>
                </div>
                <div
                    className="hidden w-px bg-border sm:block"
                    aria-hidden="true"
                />
                <div className="space-y-1">
                    <p>Burkina Faso</p>
                    <p className="font-normal normal-case italic">
                        Unité – Progrès – Justice
                    </p>
                </div>
            </div>
            <div className="mt-5 space-y-2 text-center">
                <h3 className="text-sm font-bold uppercase leading-relaxed tracking-wide sm:text-base">
                    Synthèse des rapports de rentrée des écoles primaires
                    publiques et privées de la commune de Ouagadougou
                </h3>
                <p className="text-xs text-muted-foreground sm:text-sm">
                    Année scolaire {schoolYear}
                </p>
            </div>
        </header>
    );
}

function DocumentSection({
    id,
    title,
    subtitle,
    children,
}: {
    id: string;
    title: string;
    subtitle?: string;
    children: ReactNode;
}) {
    return (
        <section id={id} className="flex scroll-mt-24 flex-col gap-3">
            <div className="border-b border-border pb-2">
                <h3 className="text-sm font-bold uppercase tracking-wide sm:text-base">
                    {title}
                </h3>
                {subtitle && (
                    <p className="mt-1 text-xs text-muted-foreground sm:text-sm">
                        {subtitle}
                    </p>
                )}
            </div>
            {children}
        </section>
    );
}

export function FinalReportDocument({
    template,
    data,
    editable,
    onDataChange,
}: {
    template: FinalReportTemplate;
    data: FinalReportData;
    editable: boolean;
    onDataChange: UpdateFinalReportData;
}) {
    function updatePrimary(
        scope: 'primary_public' | 'primary_private',
        rowKey: string,
        field: keyof PrimaryRow,
        value: NullableNumber,
    ) {
        onDataChange((current) => {
            if (scope === 'primary_public') {
                return {
                    ...current,
                    primary_public: {
                        ...current.primary_public,
                        [rowKey]: {
                            ...current.primary_public[rowKey],
                            [field]: value,
                        },
                    },
                };
            }

            return {
                ...current,
                primary_private: {
                    ...current.primary_private,
                    [rowKey]: {
                        ...current.primary_private[rowKey],
                        [field]: value,
                    },
                },
            };
        });
    }

    function updateFacility(
        rowKey: string,
        facility: FacilityKey,
        scope: 'public' | 'private',
        value: NullableNumber,
    ) {
        onDataChange((current) => ({
            ...current,
            building_facilities: {
                ...current.building_facilities,
                [rowKey]: {
                    ...current.building_facilities[rowKey],
                    [facility]: {
                        ...current.building_facilities[rowKey][facility],
                        [scope]: value,
                    },
                },
            },
        }));
    }

    function updateCep(
        scope: 'cep_with_free' | 'cep_without_free',
        rowKey: string,
        field: keyof CepRow,
        value: NullableNumber,
    ) {
        onDataChange((current) => {
            if (scope === 'cep_with_free') {
                return {
                    ...current,
                    cep_with_free: {
                        ...current.cep_with_free,
                        [rowKey]: {
                            ...current.cep_with_free[rowKey],
                            [field]: value,
                        },
                    },
                };
            }

            return {
                ...current,
                cep_without_free: {
                    ...current.cep_without_free,
                    [rowKey]: {
                        ...current.cep_without_free[rowKey],
                        [field]: value,
                    },
                },
            };
        });
    }

    function updateProvinceRate(
        field:
            | 'cep_with_free_province_rate'
            | 'cep_without_free_province_rate',
        value: NullableNumber,
    ) {
        onDataChange((current) => ({
            ...current,
            [field]: value,
        }));
    }

    function updateClasses(
        rowKey: string,
        level: ClassLevel,
        value: NullableNumber,
    ) {
        onDataChange((current) => ({
            ...current,
            secondary: {
                ...current.secondary,
                classes_open: {
                    ...current.secondary.classes_open,
                    [rowKey]: {
                        ...current.secondary.classes_open[rowKey],
                        [level]: value,
                    },
                },
            },
        }));
    }

    function updateFirstCycle(
        rowKey: string,
        level: FirstCycleLevel,
        field: 'boys' | 'girls',
        value: NullableNumber,
    ) {
        onDataChange((current) => ({
            ...current,
            secondary: {
                ...current.secondary,
                first_cycle_enrollment: {
                    ...current.secondary.first_cycle_enrollment,
                    [rowKey]: {
                        ...current.secondary.first_cycle_enrollment[rowKey],
                        [level]: {
                            ...current.secondary.first_cycle_enrollment[rowKey][
                                level
                            ],
                            [field]: value,
                        },
                    },
                },
            },
        }));
    }

    function updateSecondCycle(
        rowKey: string,
        level: SecondCycleLevel,
        field: 'boys' | 'girls',
        value: NullableNumber,
    ) {
        onDataChange((current) => ({
            ...current,
            secondary: {
                ...current.secondary,
                second_cycle_enrollment: {
                    ...current.secondary.second_cycle_enrollment,
                    [rowKey]: {
                        ...current.secondary.second_cycle_enrollment[rowKey],
                        [level]: {
                            ...current.secondary.second_cycle_enrollment[rowKey][
                                level
                            ],
                            [field]: value,
                        },
                    },
                },
            },
        }));
    }

    function updateStaff(
        rowKey: string,
        field: 'men' | 'women',
        value: NullableNumber,
    ) {
        onDataChange((current) => ({
            ...current,
            secondary: {
                ...current.secondary,
                teaching_staff: {
                    ...current.secondary.teaching_staff,
                    [rowKey]: {
                        ...current.secondary.teaching_staff[rowKey],
                        [field]: value,
                    },
                },
            },
        }));
    }

    function updateExam(
        scope: 'end_of_year_exams' | 'bep',
        rowKey: string,
        field: keyof ExamRow,
        value: NullableNumber,
    ) {
        onDataChange((current) => {
            if (scope === 'end_of_year_exams') {
                return {
                    ...current,
                    secondary: {
                        ...current.secondary,
                        end_of_year_exams: {
                            ...current.secondary.end_of_year_exams,
                            [rowKey]: {
                                ...current.secondary.end_of_year_exams[rowKey],
                                [field]: value,
                            },
                        },
                    },
                };
            }

            return {
                ...current,
                secondary: {
                    ...current.secondary,
                    bep: {
                        ...current.secondary.bep,
                        [rowKey]: {
                            ...current.secondary.bep[rowKey],
                            [field]: value,
                        },
                    },
                },
            };
        });
    }

    return (
        <div className="flex flex-col gap-8">
            <ReportIdentity schoolYear={template.school_year} />

            <nav
                aria-label="Sommaire du rapport final"
                className="flex flex-wrap gap-2"
            >
                {sectionLinks.map((section) => (
                    <a
                        key={section.id}
                        href={`#${section.id}`}
                        className="rounded-full border border-border bg-background px-3 py-1 text-xs font-medium transition-colors hover:bg-muted"
                    >
                        {section.label}
                    </a>
                ))}
            </nav>

            <DocumentSection
                id="ecoles-publiques"
                title="Données des écoles publiques"
            >
                <PrimaryTable
                    rows={template.ceb_rows}
                    values={data.primary_public}
                    editable={editable}
                    onChange={(rowKey, field, value) =>
                        updatePrimary('primary_public', rowKey, field, value)
                    }
                />
            </DocumentSection>

            <DocumentSection
                id="ecoles-privees"
                title="Données des écoles privées"
            >
                <PrimaryTable
                    rows={template.ceb_rows}
                    values={data.primary_private}
                    editable={editable}
                    onChange={(rowKey, field, value) =>
                        updatePrimary('primary_private', rowKey, field, value)
                    }
                />
            </DocumentSection>

            <DocumentSection
                id="synthese-primaire"
                title="Synthèse du public et du privé"
            >
                <PrimarySummaryTable
                    rows={template.ceb_rows}
                    publicValues={data.primary_public}
                    privateValues={data.primary_private}
                />
            </DocumentSection>

            <DocumentSection id="locaux" title="Situation des locaux">
                <FacilityTable
                    rows={template.ceb_rows}
                    values={data.building_facilities}
                    editable={editable}
                    onChange={updateFacility}
                />
            </DocumentSection>

            <DocumentSection
                id="cep-avec-libres"
                title="Résultats des candidats au CEP 2026 avec candidats libres de la commune de Ouagadougou"
            >
                <CepTable
                    rows={template.ceb_rows}
                    values={data.cep_with_free}
                    editable={editable}
                    onChange={(rowKey, field, value) =>
                        updateCep('cep_with_free', rowKey, field, value)
                    }
                    provinceRate={data.cep_with_free_province_rate}
                    onProvinceRateChange={(value) =>
                        updateProvinceRate(
                            'cep_with_free_province_rate',
                            value,
                        )
                    }
                    provinceInputId="cep-with-free-province-rate"
                />
            </DocumentSection>

            <DocumentSection
                id="cep-sans-libres"
                title="Résultats des candidats au CEP 2026 sans candidats libres de la commune de Ouagadougou"
            >
                <CepTable
                    rows={template.ceb_rows}
                    values={data.cep_without_free}
                    editable={editable}
                    onChange={(rowKey, field, value) =>
                        updateCep('cep_without_free', rowKey, field, value)
                    }
                    provinceRate={data.cep_without_free_province_rate}
                    onProvinceRateChange={(value) =>
                        updateProvinceRate(
                            'cep_without_free_province_rate',
                            value,
                        )
                    }
                    provinceInputId="cep-without-free-province-rate"
                />
            </DocumentSection>

            <div className="rounded-lg border border-border bg-muted/20 px-4 py-4 text-center">
                <h3 className="text-sm font-bold uppercase tracking-wide sm:text-base">
                    Synthèse des rapports de rentrée des établissements
                    municipaux d’enseignement secondaire
                </h3>
                <p className="mt-1 text-xs font-semibold uppercase tracking-wide">
                    Année scolaire {template.school_year}
                </p>
            </div>

            <DocumentSection
                id="secondaire-classes"
                title="I - Nombre de classes ouvertes"
            >
                <ClassesTable
                    rows={template.secondary_rows}
                    values={data.secondary.classes_open}
                    editable={editable}
                    onChange={updateClasses}
                />
            </DocumentSection>

            <DocumentSection
                id="secondaire-premier-cycle"
                title="II - Effectifs des élèves — A. Premier cycle"
            >
                <EnrollmentCycleTable
                    rows={template.secondary_rows}
                    levels={firstCycleColumns}
                    values={data.secondary.first_cycle_enrollment}
                    editable={editable}
                    onChange={updateFirstCycle}
                    tableLabel="Effectifs des élèves du premier cycle"
                />
            </DocumentSection>

            <DocumentSection
                id="secondaire-second-cycle"
                title="II - Effectifs des élèves — B. Second cycle"
            >
                <EnrollmentCycleTable
                    rows={template.secondary_rows}
                    levels={secondCycleColumns}
                    values={data.secondary.second_cycle_enrollment}
                    editable={editable}
                    onChange={updateSecondCycle}
                    tableLabel="Effectifs des élèves du second cycle"
                />
            </DocumentSection>

            <DocumentSection
                id="secondaire-total"
                title="II - Effectifs des élèves — C. Total effectifs toutes classes confondues"
            >
                <ConsolidatedEnrollmentTable
                    rows={template.secondary_rows}
                    firstCycle={data.secondary.first_cycle_enrollment}
                    secondCycle={data.secondary.second_cycle_enrollment}
                />
            </DocumentSection>

            <DocumentSection
                id="secondaire-personnel"
                title="III - Personnel enseignant"
            >
                <StaffTable
                    rows={template.secondary_rows}
                    values={data.secondary.teaching_staff}
                    editable={editable}
                    onChange={updateStaff}
                />
            </DocumentSection>

            <DocumentSection
                id="secondaire-examens"
                title="III - Résultats des examens de fin d’année"
            >
                <ExamTable
                    rows={template.exam_rows}
                    values={data.secondary.end_of_year_exams}
                    editable={editable}
                    onChange={(rowKey, field, value) =>
                        updateExam(
                            'end_of_year_exams',
                            rowKey,
                            field,
                            value,
                        )
                    }
                    tableLabel="Résultats des examens de fin d’année"
                />
            </DocumentSection>

            <DocumentSection
                id="secondaire-bep"
                title="Résultat du BEP 2025-2026"
            >
                <ExamTable
                    rows={template.bep_rows}
                    values={data.secondary.bep}
                    editable={editable}
                    onChange={(rowKey, field, value) =>
                        updateExam('bep', rowKey, field, value)
                    }
                    tableLabel="Résultats du BEP"
                />
            </DocumentSection>
        </div>
    );
}
