import type { ReactNode } from 'react';
import { Input } from '@/components/ui/input';
import type {
    CepRow,
    ClassLevel,
    EnrollmentValue,
    ExamRow,
    FacilityKey,
    FacilityRow,
    FinalReportData,
    FirstCycleRow,
    NullableNumber,
    PrimaryRow,
    SecondCycleRow,
    StaffRow,
    TemplateRow,
} from '@/components/final-report/final-report-types';
import {
    classLevelColumns,
    combined,
    facilityColumns,
    firstCycleColumns,
    formatNumber,
    formatRate,
    primaryFieldColumns,
    secondCycleColumns,
    sumIfComplete,
    sumOrDash,
} from '@/components/final-report/final-report-types';

const tableClass = 'w-full min-w-max border-collapse text-xs sm:text-sm';
const headerClass =
    'border border-border bg-muted/60 px-2 py-1.5 text-center text-[11px] font-semibold uppercase leading-tight';
const rowHeaderClass =
    'border border-border bg-muted/20 px-2 py-1.5 text-left font-medium';
const numberClass =
    'border border-border px-2 py-1.5 text-right tabular-nums whitespace-nowrap';
const totalClass = 'bg-muted/40 font-semibold';
const inputClass =
    'h-8 w-20 rounded-md border border-input bg-background px-2 text-right text-xs tabular-nums shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 sm:text-sm';

function parseInteger(raw: string): NullableNumber {
    if (raw.trim() === '') {
        return null;
    }

    const parsed = Number(raw);

    if (!Number.isFinite(parsed) || parsed < 0) {
        return null;
    }

    return Math.trunc(parsed);
}

function parsePercentage(raw: string): NullableNumber {
    if (raw.trim() === '') {
        return null;
    }

    const parsed = Number(raw.replace(',', '.'));

    return Number.isFinite(parsed) ? parsed : null;
}

function NumberInput({
    value,
    onChange,
    ariaLabel,
}: {
    value: NullableNumber;
    onChange: (value: NullableNumber) => void;
    ariaLabel: string;
}) {
    return (
        <input
            type="number"
            min={0}
            step={1}
            inputMode="numeric"
            value={value ?? ''}
            aria-label={ariaLabel}
            onChange={(event) => onChange(parseInteger(event.target.value))}
            className={inputClass}
        />
    );
}

function NumericCell({
    value,
    onChange,
    ariaLabel,
    editable,
    isTotal = false,
}: {
    value: NullableNumber;
    onChange?: (value: NullableNumber) => void;
    ariaLabel: string;
    editable: boolean;
    isTotal?: boolean;
}) {
    return (
        <td
            className={`${numberClass} ${isTotal ? totalClass : ''}`}
        >
            {editable && onChange ? (
                <NumberInput
                    value={value}
                    onChange={onChange}
                    ariaLabel={ariaLabel}
                />
            ) : (
                formatNumber(value)
            )}
        </td>
    );
}

function ScrollTable({
    label,
    children,
}: {
    label: string;
    children: ReactNode;
}) {
    return (
        <div
            className="overflow-x-auto rounded-lg border border-border"
            role="region"
            aria-label={label}
            tabIndex={0}
        >
            <table className={tableClass}>{children}</table>
        </div>
    );
}

export function PrimaryTable({
    rows,
    values,
    editable,
    onChange,
    totalLabel = 'TOTAL',
    effectifTitle = 'Effectif des élèves',
}: {
    rows: TemplateRow[];
    values: Record<string, PrimaryRow>;
    editable: boolean;
    onChange: (
        rowKey: string,
        field: keyof PrimaryRow,
        value: NullableNumber,
    ) => void;
    totalLabel?: string;
    effectifTitle?: string;
}) {
    const totalSchools = sumOrDash(
        rows.map((row) => values[row.key]?.schools),
    );
    const totalClasses = sumOrDash(
        rows.map((row) => values[row.key]?.classes),
    );
    const totalTeachers = sumOrDash(
        rows.map((row) => values[row.key]?.teachers),
    );
    const totalBoys = sumOrDash(rows.map((row) => values[row.key]?.boys));
    const totalGirls = sumOrDash(rows.map((row) => values[row.key]?.girls));
    const totalStudents = sumOrDash(
        rows.map((row) =>
            combined(values[row.key]?.boys, values[row.key]?.girls),
        ),
    );

    return (
        <ScrollTable label="Effectifs des écoles primaires">
            <thead>
                <tr>
                    <th rowSpan={2} className={headerClass}>
                        CEB
                    </th>
                    <th rowSpan={2} className={headerClass}>
                        Nbre d’écoles
                    </th>
                    <th rowSpan={2} className={headerClass}>
                        Nbre de classes
                    </th>
                    <th rowSpan={2} className={headerClass}>
                        Nbre d’enseignants en classe
                    </th>
                    <th colSpan={3} className={headerClass}>
                        {effectifTitle}
                    </th>
                </tr>
                <tr>
                    <th className={headerClass}>Garçons</th>
                    <th className={headerClass}>Filles</th>
                    <th className={headerClass}>Total</th>
                </tr>
            </thead>
            <tbody>
                {rows.map((row) => {
                    const rowValues = values[row.key];

                    return (
                        <tr key={row.key}>
                            <th scope="row" className={rowHeaderClass}>
                                {row.label}
                            </th>
                            <NumericCell
                                value={rowValues?.schools ?? null}
                                editable={editable}
                                ariaLabel={`${row.label} — Nbre d’écoles`}
                                onChange={(value) =>
                                    onChange(row.key, 'schools', value)
                                }
                            />
                            <NumericCell
                                value={rowValues?.classes ?? null}
                                editable={editable}
                                ariaLabel={`${row.label} — Nbre de classes`}
                                onChange={(value) =>
                                    onChange(row.key, 'classes', value)
                                }
                            />
                            <NumericCell
                                value={rowValues?.teachers ?? null}
                                editable={editable}
                                ariaLabel={`${row.label} — Nbre d’enseignants en classe`}
                                onChange={(value) =>
                                    onChange(row.key, 'teachers', value)
                                }
                            />
                            <NumericCell
                                value={rowValues?.boys ?? null}
                                editable={editable}
                                ariaLabel={`${row.label} — Effectif garçons`}
                                onChange={(value) =>
                                    onChange(row.key, 'boys', value)
                                }
                            />
                            <NumericCell
                                value={rowValues?.girls ?? null}
                                editable={editable}
                                ariaLabel={`${row.label} — Effectif filles`}
                                onChange={(value) =>
                                    onChange(row.key, 'girls', value)
                                }
                            />
                            <td className={numberClass}>
                                {formatNumber(
                                    combined(
                                        rowValues?.boys,
                                        rowValues?.girls,
                                    ),
                                )}
                            </td>
                        </tr>
                    );
                })}
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row" className={`${rowHeaderClass} ${totalClass}`}>
                        {totalLabel}
                    </th>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalSchools)}
                    </td>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalClasses)}
                    </td>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalTeachers)}
                    </td>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalBoys)}
                    </td>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalGirls)}
                    </td>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalStudents)}
                    </td>
                </tr>
            </tfoot>
        </ScrollTable>
    );
}

export function PrimarySummaryTable({
    rows,
    publicValues,
    privateValues,
}: {
    rows: TemplateRow[];
    publicValues: Record<string, PrimaryRow>;
    privateValues: Record<string, PrimaryRow>;
}) {
    const derivedRows = rows.map((row) => ({
        row,
        values: {
            schools: combined(
                publicValues[row.key]?.schools,
                privateValues[row.key]?.schools,
            ),
            classes: combined(
                publicValues[row.key]?.classes,
                privateValues[row.key]?.classes,
            ),
            teachers: combined(
                publicValues[row.key]?.teachers,
                privateValues[row.key]?.teachers,
            ),
            boys: combined(
                publicValues[row.key]?.boys,
                privateValues[row.key]?.boys,
            ),
            girls: combined(
                publicValues[row.key]?.girls,
                privateValues[row.key]?.girls,
            ),
        },
    }));

    const totalSchools = sumOrDash(derivedRows.map((entry) => entry.values.schools));
    const totalClasses = sumOrDash(derivedRows.map((entry) => entry.values.classes));
    const totalTeachers = sumOrDash(derivedRows.map((entry) => entry.values.teachers));
    const totalBoys = sumOrDash(derivedRows.map((entry) => entry.values.boys));
    const totalGirls = sumOrDash(derivedRows.map((entry) => entry.values.girls));
    const totalStudents = sumOrDash(
        derivedRows.map((entry) =>
            combined(entry.values.boys, entry.values.girls),
        ),
    );

    return (
        <ScrollTable label="Synthèse des effectifs du public et du privé">
            <thead>
                <tr>
                    <th rowSpan={2} className={headerClass}>
                        CEB
                    </th>
                    <th rowSpan={2} className={headerClass}>
                        Nbre d’écoles
                    </th>
                    <th rowSpan={2} className={headerClass}>
                        Nbre de classes
                    </th>
                    <th rowSpan={2} className={headerClass}>
                        Nbre d’enseignants en classe
                    </th>
                    <th colSpan={3} className={headerClass}>
                        Effectif général des élèves
                    </th>
                </tr>
                <tr>
                    <th className={headerClass}>Garçons</th>
                    <th className={headerClass}>Filles</th>
                    <th className={headerClass}>Total</th>
                </tr>
            </thead>
            <tbody>
                {derivedRows.map(({ row, values }) => (
                    <tr key={row.key}>
                        <th scope="row" className={rowHeaderClass}>
                            {row.label}
                        </th>
                        <td className={numberClass}>{formatNumber(values.schools)}</td>
                        <td className={numberClass}>{formatNumber(values.classes)}</td>
                        <td className={numberClass}>{formatNumber(values.teachers)}</td>
                        <td className={numberClass}>{formatNumber(values.boys)}</td>
                        <td className={numberClass}>{formatNumber(values.girls)}</td>
                        <td className={numberClass}>
                            {formatNumber(combined(values.boys, values.girls))}
                        </td>
                    </tr>
                ))}
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row" className={`${rowHeaderClass} ${totalClass}`}>
                        TOTAL
                    </th>
                    <td className={`${numberClass} ${totalClass}`}>{formatNumber(totalSchools)}</td>
                    <td className={`${numberClass} ${totalClass}`}>{formatNumber(totalClasses)}</td>
                    <td className={`${numberClass} ${totalClass}`}>{formatNumber(totalTeachers)}</td>
                    <td className={`${numberClass} ${totalClass}`}>{formatNumber(totalBoys)}</td>
                    <td className={`${numberClass} ${totalClass}`}>{formatNumber(totalGirls)}</td>
                    <td className={`${numberClass} ${totalClass}`}>{formatNumber(totalStudents)}</td>
                </tr>
            </tfoot>
        </ScrollTable>
    );
}

export type UpdateFinalReportData = (
    updater: (current: FinalReportData) => FinalReportData,
) => void;

export function FacilityTable({
    rows,
    values,
    editable,
    onChange,
}: {
    rows: TemplateRow[];
    values: Record<string, FacilityRow>;
    editable: boolean;
    onChange: (
        rowKey: string,
        facility: FacilityKey,
        scope: 'public' | 'private',
        value: NullableNumber,
    ) => void;
}) {
    return (
        <ScrollTable label="Situation des locaux par CEB">
            <thead>
                <tr>
                    <th rowSpan={2} className={headerClass}>
                        CEB
                    </th>
                    {facilityColumns.map((column) => (
                        <th
                            key={column.key}
                            colSpan={3}
                            className={headerClass}
                        >
                            {column.label}
                        </th>
                    ))}
                </tr>
                <tr>
                    {facilityColumns.flatMap((column) => [
                        <th key={`${column.key}-public`} className={headerClass}>
                            Pub
                        </th>,
                        <th key={`${column.key}-private`} className={headerClass}>
                            Priv
                        </th>,
                        <th key={`${column.key}-total`} className={headerClass}>
                            Total
                        </th>,
                    ])}
                </tr>
            </thead>
            <tbody>
                {rows.map((row) => (
                    <tr key={row.key}>
                        <th scope="row" className={rowHeaderClass}>
                            {row.label}
                        </th>
                        {facilityColumns.flatMap((column) => {
                            const cell = values[row.key]?.[column.key] ?? {
                                public: null,
                                private: null,
                            };

                            return [
                                <NumericCell
                                    key={`${row.key}-${column.key}-public`}
                                    value={cell.public}
                                    editable={editable}
                                    ariaLabel={`${row.label} — ${column.label} — Public`}
                                    onChange={(value) =>
                                        onChange(
                                            row.key,
                                            column.key,
                                            'public',
                                            value,
                                        )
                                    }
                                />,
                                <NumericCell
                                    key={`${row.key}-${column.key}-private`}
                                    value={cell.private}
                                    editable={editable}
                                    ariaLabel={`${row.label} — ${column.label} — Privé`}
                                    onChange={(value) =>
                                        onChange(
                                            row.key,
                                            column.key,
                                            'private',
                                            value,
                                        )
                                    }
                                />,
                                <td
                                    key={`${row.key}-${column.key}-total`}
                                    className={numberClass}
                                >
                                    {formatNumber(
                                        combined(cell.public, cell.private),
                                    )}
                                </td>,
                            ];
                        })}
                    </tr>
                ))}
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row" className={`${rowHeaderClass} ${totalClass}`}>
                        COMMUNE
                    </th>
                    {facilityColumns.flatMap((column) => {
                        const publicTotal = sumOrDash(
                            rows.map(
                                (row) =>
                                    values[row.key]?.[column.key]?.public,
                            ),
                        );
                        const privateTotal = sumOrDash(
                            rows.map(
                                (row) =>
                                    values[row.key]?.[column.key]?.private,
                            ),
                        );
                        const grandTotal = sumOrDash(
                            rows.map((row) =>
                                combined(
                                    values[row.key]?.[column.key]?.public,
                                    values[row.key]?.[column.key]?.private,
                                ),
                            ),
                        );

                        return [
                            <td
                                key={`${column.key}-public-total`}
                                className={`${numberClass} ${totalClass}`}
                            >
                                {formatNumber(publicTotal)}
                            </td>,
                            <td
                                key={`${column.key}-private-total`}
                                className={`${numberClass} ${totalClass}`}
                            >
                                {formatNumber(privateTotal)}
                            </td>,
                            <td
                                key={`${column.key}-grand-total`}
                                className={`${numberClass} ${totalClass}`}
                            >
                                {formatNumber(grandTotal)}
                            </td>,
                        ];
                    })}
                </tr>
            </tfoot>
        </ScrollTable>
    );
}

export function CepTable({
    rows,
    values,
    editable,
    onChange,
    provinceRate,
    onProvinceRateChange,
    provinceInputId,
}: {
    rows: TemplateRow[];
    values: Record<string, CepRow>;
    editable: boolean;
    onChange: (
        rowKey: string,
        field: keyof CepRow,
        value: NullableNumber,
    ) => void;
    provinceRate: NullableNumber;
    onProvinceRateChange: (value: NullableNumber) => void;
    provinceInputId: string;
}) {
    const totalPresentedF = sumOrDash(
        rows.map((row) => values[row.key]?.presented_f),
    );
    const totalPresentedG = sumOrDash(
        rows.map((row) => values[row.key]?.presented_g),
    );
    const totalPresented = sumOrDash(
        rows.map((row) =>
            combined(
                values[row.key]?.presented_f,
                values[row.key]?.presented_g,
            ),
        ),
    );
    const totalAdmittedF = sumOrDash(
        rows.map((row) => values[row.key]?.admitted_f),
    );
    const totalAdmittedG = sumOrDash(
        rows.map((row) => values[row.key]?.admitted_g),
    );
    const totalAdmitted = sumOrDash(
        rows.map((row) =>
            combined(
                values[row.key]?.admitted_f,
                values[row.key]?.admitted_g,
            ),
        ),
    );

    return (
        <div className="flex flex-col gap-3">
            <ScrollTable label="Résultats des candidats au CEP">
                <thead>
                    <tr>
                        <th rowSpan={2} className={headerClass}>
                            CEB
                        </th>
                        <th colSpan={3} className={headerClass}>
                            Présents
                        </th>
                        <th colSpan={3} className={headerClass}>
                            Admis
                        </th>
                        <th colSpan={3} className={headerClass}>
                            Taux de succès
                        </th>
                    </tr>
                    <tr>
                        {[
                            'Filles',
                            'Garçons',
                            'Total',
                            'Filles',
                            'Garçons',
                            'Total',
                            'Filles',
                            'Garçons',
                            'Total',
                        ].map((label, index) => (
                            <th key={`${label}-${index}`} className={headerClass}>
                                {label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => {
                        const rowValues = values[row.key];
                        const presentedTotal = sumOrDash([
                            rowValues?.presented_f,
                            rowValues?.presented_g,
                        ]);
                        const admittedTotal = sumOrDash([
                            rowValues?.admitted_f,
                            rowValues?.admitted_g,
                        ]);
                        const completePresented = sumIfComplete([
                            rowValues?.presented_f,
                            rowValues?.presented_g,
                        ]);
                        const completeAdmitted = sumIfComplete([
                            rowValues?.admitted_f,
                            rowValues?.admitted_g,
                        ]);

                        return (
                            <tr key={row.key}>
                                <th scope="row" className={rowHeaderClass}>
                                    {row.label}
                                </th>
                                <NumericCell
                                    value={rowValues?.presented_f ?? null}
                                    editable={editable}
                                    ariaLabel={`${row.label} — CEP présents filles`}
                                    onChange={(value) =>
                                        onChange(row.key, 'presented_f', value)
                                    }
                                />
                                <NumericCell
                                    value={rowValues?.presented_g ?? null}
                                    editable={editable}
                                    ariaLabel={`${row.label} — CEP présents garçons`}
                                    onChange={(value) =>
                                        onChange(row.key, 'presented_g', value)
                                    }
                                />
                                <td className={numberClass}>
                                    {formatNumber(presentedTotal)}
                                </td>
                                <NumericCell
                                    value={rowValues?.admitted_f ?? null}
                                    editable={editable}
                                    ariaLabel={`${row.label} — CEP admis filles`}
                                    onChange={(value) =>
                                        onChange(row.key, 'admitted_f', value)
                                    }
                                />
                                <NumericCell
                                    value={rowValues?.admitted_g ?? null}
                                    editable={editable}
                                    ariaLabel={`${row.label} — CEP admis garçons`}
                                    onChange={(value) =>
                                        onChange(row.key, 'admitted_g', value)
                                    }
                                />
                                <td className={numberClass}>
                                    {formatNumber(admittedTotal)}
                                </td>
                                <td className={numberClass}>
                                    {formatRate(
                                        rowValues?.admitted_f,
                                        rowValues?.presented_f,
                                    )}
                                </td>
                                <td className={numberClass}>
                                    {formatRate(
                                        rowValues?.admitted_g,
                                        rowValues?.presented_g,
                                    )}
                                </td>
                                <td className={numberClass}>
                                    {formatRate(completeAdmitted, completePresented)}
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row" className={`${rowHeaderClass} ${totalClass}`}>
                            TOTAL
                        </th>
                        <td className={`${numberClass} ${totalClass}`}>{formatNumber(totalPresentedF)}</td>
                        <td className={`${numberClass} ${totalClass}`}>{formatNumber(totalPresentedG)}</td>
                        <td className={`${numberClass} ${totalClass}`}>{formatNumber(totalPresented)}</td>
                        <td className={`${numberClass} ${totalClass}`}>{formatNumber(totalAdmittedF)}</td>
                        <td className={`${numberClass} ${totalClass}`}>{formatNumber(totalAdmittedG)}</td>
                        <td className={`${numberClass} ${totalClass}`}>{formatNumber(totalAdmitted)}</td>
                        <td className={`${numberClass} ${totalClass}`}>{formatRate(totalAdmittedF, totalPresentedF)}</td>
                        <td className={`${numberClass} ${totalClass}`}>{formatRate(totalAdmittedG, totalPresentedG)}</td>
                        <td className={`${numberClass} ${totalClass}`}>{formatRate(totalAdmitted, totalPresented)}</td>
                    </tr>
                </tfoot>
            </ScrollTable>

            <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-muted/20 px-4 py-3">
                <label
                    htmlFor={provinceInputId}
                    className="text-sm font-semibold uppercase tracking-wide"
                >
                    Pourcentage de la province
                </label>
                <div className="flex items-center gap-2">
                    {editable ? (
                        <>
                            <Input
                                id={provinceInputId}
                                type="number"
                                min={0}
                                max={100}
                                step={0.01}
                                value={provinceRate ?? ''}
                                aria-label="Pourcentage de la province"
                                onChange={(event) =>
                                    onProvinceRateChange(
                                        parsePercentage(event.target.value),
                                    )
                                }
                                className="h-9 w-28 text-right tabular-nums"
                            />
                            <span className="text-sm text-muted-foreground">%</span>
                        </>
                    ) : (
                        <span className="font-semibold tabular-nums">
                            {provinceRate === null
                                ? '—'
                                : `${provinceRate.toFixed(2).replace('.', ',')} %`}
                        </span>
                    )}
                </div>
            </div>
        </div>
    );
}

export function ClassesTable({
    rows,
    values,
    editable,
    onChange,
}: {
    rows: TemplateRow[];
    values: Record<string, Record<ClassLevel, NullableNumber>>;
    editable: boolean;
    onChange: (
        rowKey: string,
        level: ClassLevel,
        value: NullableNumber,
    ) => void;
}) {
    const levelTotals = Object.fromEntries(
        classLevelColumns.map((column) => [
            column.key,
            sumOrDash(rows.map((row) => values[row.key]?.[column.key])),
        ]),
    ) as Record<ClassLevel, NullableNumber>;
    const grandTotal = sumOrDash(
        rows.flatMap((row) =>
            classLevelColumns.map((column) => values[row.key]?.[column.key]),
        ),
    );

    return (
        <ScrollTable label="Nombre de classes ouvertes dans le secondaire">
            <thead>
                <tr>
                    <th className={headerClass}>N° d’ordre</th>
                    <th className={headerClass}>Établissements</th>
                    {classLevelColumns.map((column) => (
                        <th key={column.key} className={headerClass}>
                            {column.label}
                        </th>
                    ))}
                    <th className={headerClass}>TOTAL</th>
                </tr>
            </thead>
            <tbody>
                {rows.map((row, index) => {
                    const rowValues = values[row.key];
                    const rowTotal = sumOrDash(
                        classLevelColumns.map(
                            (column) => rowValues?.[column.key],
                        ),
                    );

                    return (
                        <tr key={row.key}>
                            <td className={`${numberClass} text-center`}>
                                {String(index + 1).padStart(2, '0')}
                            </td>
                            <th scope="row" className={rowHeaderClass}>
                                {row.label}
                            </th>
                            {classLevelColumns.map((column) => (
                                <NumericCell
                                    key={`${row.key}-${column.key}`}
                                    value={rowValues?.[column.key] ?? null}
                                    editable={editable}
                                    ariaLabel={`${row.label} — Classes ${column.label}`}
                                    onChange={(value) =>
                                        onChange(row.key, column.key, value)
                                    }
                                />
                            ))}
                            <td className={numberClass}>
                                {formatNumber(rowTotal)}
                            </td>
                        </tr>
                    );
                })}
            </tbody>
            <tfoot>
                <tr>
                    <th colSpan={2} className={`${rowHeaderClass} ${totalClass}`}>
                        TOTAL
                    </th>
                    {classLevelColumns.map((column) => (
                        <td
                            key={`${column.key}-total`}
                            className={`${numberClass} ${totalClass}`}
                        >
                            {formatNumber(levelTotals[column.key])}
                        </td>
                    ))}
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(grandTotal)}
                    </td>
                </tr>
            </tfoot>
        </ScrollTable>
    );
}

export function EnrollmentCycleTable<Level extends string>({
    rows,
    levels,
    values,
    editable,
    onChange,
    tableLabel,
}: {
    rows: TemplateRow[];
    levels: Array<{ key: Level; label: string }>;
    values: Record<string, Record<Level, EnrollmentValue>>;
    editable: boolean;
    onChange: (
        rowKey: string,
        level: Level,
        field: 'boys' | 'girls',
        value: NullableNumber,
    ) => void;
    tableLabel: string;
}) {
    const totalBoys = sumOrDash(
        rows.flatMap((row) =>
            levels.map((level) => values[row.key]?.[level.key]?.boys),
        ),
    );
    const totalGirls = sumOrDash(
        rows.flatMap((row) =>
            levels.map((level) => values[row.key]?.[level.key]?.girls),
        ),
    );
    const totalStudents = sumOrDash(
        rows.flatMap((row) =>
            levels.map((level) =>
                combined(
                    values[row.key]?.[level.key]?.boys,
                    values[row.key]?.[level.key]?.girls,
                ),
            ),
        ),
    );

    return (
        <ScrollTable label={tableLabel}>
            <thead>
                <tr>
                    <th rowSpan={2} className={headerClass}>
                        N° d’ordre
                    </th>
                    <th rowSpan={2} className={headerClass}>
                        Établissements
                    </th>
                    {levels.map((level) => (
                        <th
                            key={`${level.key}-head`}
                            colSpan={3}
                            className={headerClass}
                        >
                            {level.label}
                        </th>
                    ))}
                    <th colSpan={3} className={headerClass}>
                        TOTAL
                    </th>
                </tr>
                <tr>
                    {levels.flatMap((level) => [
                        <th
                            key={`${level.key}-boys-head`}
                            className={headerClass}
                        >
                            G
                        </th>,
                        <th
                            key={`${level.key}-girls-head`}
                            className={headerClass}
                        >
                            F
                        </th>,
                        <th
                            key={`${level.key}-total-head`}
                            className={headerClass}
                        >
                            T
                        </th>,
                    ])}
                    <th className={headerClass}>G</th>
                    <th className={headerClass}>F</th>
                    <th className={headerClass}>T</th>
                </tr>
            </thead>
            <tbody>
                {rows.map((row, index) => {
                    const rowValues = values[row.key];
                    const rowBoys = sumOrDash(
                        levels.map((level) => rowValues?.[level.key]?.boys),
                    );
                    const rowGirls = sumOrDash(
                        levels.map((level) => rowValues?.[level.key]?.girls),
                    );
                    const rowStudents = sumOrDash(
                        levels.map((level) =>
                            combined(
                                rowValues?.[level.key]?.boys,
                                rowValues?.[level.key]?.girls,
                            ),
                        ),
                    );

                    return (
                        <tr key={row.key}>
                            <td className={`${numberClass} text-center`}>
                                {String(index + 1).padStart(2, '0')}
                            </td>
                            <th scope="row" className={rowHeaderClass}>
                                {row.label}
                            </th>
                            {levels.flatMap((level) => {
                                const entry = rowValues?.[level.key] ?? {
                                    boys: null,
                                    girls: null,
                                };

                                return [
                                    <NumericCell
                                        key={`${row.key}-${level.key}-boys`}
                                        value={entry.boys}
                                        editable={editable}
                                        ariaLabel={`${row.label} — ${level.label} garçons`}
                                        onChange={(value) =>
                                            onChange(
                                                row.key,
                                                level.key,
                                                'boys',
                                                value,
                                            )
                                        }
                                    />,
                                    <NumericCell
                                        key={`${row.key}-${level.key}-girls`}
                                        value={entry.girls}
                                        editable={editable}
                                        ariaLabel={`${row.label} — ${level.label} filles`}
                                        onChange={(value) =>
                                            onChange(
                                                row.key,
                                                level.key,
                                                'girls',
                                                value,
                                            )
                                        }
                                    />,
                                    <td
                                        key={`${row.key}-${level.key}-total`}
                                        className={numberClass}
                                    >
                                        {formatNumber(
                                            combined(entry.boys, entry.girls),
                                        )}
                                    </td>,
                                ];
                            })}
                            <td className={numberClass}>{formatNumber(rowBoys)}</td>
                            <td className={numberClass}>{formatNumber(rowGirls)}</td>
                            <td className={numberClass}>
                                {formatNumber(rowStudents)}
                            </td>
                        </tr>
                    );
                })}
            </tbody>
            <tfoot>
                <tr>
                    <th colSpan={2} className={`${rowHeaderClass} ${totalClass}`}>
                        TOTAL
                    </th>
                    {levels.flatMap((level) => {
                        const boys = sumOrDash(
                            rows.map(
                                (row) => values[row.key]?.[level.key]?.boys,
                            ),
                        );
                        const girls = sumOrDash(
                            rows.map(
                                (row) => values[row.key]?.[level.key]?.girls,
                            ),
                        );
                        const students = sumOrDash(
                            rows.map((row) =>
                                combined(
                                    values[row.key]?.[level.key]?.boys,
                                    values[row.key]?.[level.key]?.girls,
                                ),
                            ),
                        );

                        return [
                            <td
                                key={`${level.key}-boys-total`}
                                className={`${numberClass} ${totalClass}`}
                            >
                                {formatNumber(boys)}
                            </td>,
                            <td
                                key={`${level.key}-girls-total`}
                                className={`${numberClass} ${totalClass}`}
                            >
                                {formatNumber(girls)}
                            </td>,
                            <td
                                key={`${level.key}-students-total`}
                                className={`${numberClass} ${totalClass}`}
                            >
                                {formatNumber(students)}
                            </td>,
                        ];
                    })}
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalBoys)}
                    </td>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalGirls)}
                    </td>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalStudents)}
                    </td>
                </tr>
            </tfoot>
        </ScrollTable>
    );
}

export function ConsolidatedEnrollmentTable({
    rows,
    firstCycle,
    secondCycle,
}: {
    rows: TemplateRow[];
    firstCycle: Record<string, FirstCycleRow>;
    secondCycle: Record<string, SecondCycleRow>;
}) {
    const derivedRows = rows.map((row) => {
        const first = firstCycle[row.key];
        const second = secondCycle[row.key];

        return {
            row,
            boys: sumOrDash([
                ...firstCycleColumns.map((level) => first?.[level.key]?.boys),
                ...secondCycleColumns.map(
                    (level) => second?.[level.key]?.boys,
                ),
            ]),
            girls: sumOrDash([
                ...firstCycleColumns.map((level) => first?.[level.key]?.girls),
                ...secondCycleColumns.map(
                    (level) => second?.[level.key]?.girls,
                ),
            ]),
            total: sumOrDash([
                ...firstCycleColumns.map((level) =>
                    combined(
                        first?.[level.key]?.boys,
                        first?.[level.key]?.girls,
                    ),
                ),
                ...secondCycleColumns.map((level) =>
                    combined(
                        second?.[level.key]?.boys,
                        second?.[level.key]?.girls,
                    ),
                ),
            ]),
        };
    });

    const totalBoys = sumOrDash(derivedRows.map((entry) => entry.boys));
    const totalGirls = sumOrDash(derivedRows.map((entry) => entry.girls));
    const totalStudents = sumOrDash(derivedRows.map((entry) => entry.total));

    return (
        <ScrollTable label="Total des effectifs toutes classes confondues">
            <thead>
                <tr>
                    <th className={headerClass}>N° d’ordre</th>
                    <th className={headerClass}>Établissements</th>
                    <th className={headerClass}>Garçons</th>
                    <th className={headerClass}>Filles</th>
                    <th className={headerClass}>Total</th>
                </tr>
            </thead>
            <tbody>
                {derivedRows.map(({ row, boys, girls, total }, index) => (
                    <tr key={row.key}>
                        <td className={`${numberClass} text-center`}>
                            {String(index + 1).padStart(2, '0')}
                        </td>
                        <th scope="row" className={rowHeaderClass}>
                            {row.label}
                        </th>
                        <td className={numberClass}>{formatNumber(boys)}</td>
                        <td className={numberClass}>{formatNumber(girls)}</td>
                        <td className={numberClass}>{formatNumber(total)}</td>
                    </tr>
                ))}
            </tbody>
            <tfoot>
                <tr>
                    <th colSpan={2} className={`${rowHeaderClass} ${totalClass}`}>
                        TOTAL EMES
                    </th>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalBoys)}
                    </td>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalGirls)}
                    </td>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalStudents)}
                    </td>
                </tr>
            </tfoot>
        </ScrollTable>
    );
}

export function StaffTable({
    rows,
    values,
    editable,
    onChange,
}: {
    rows: TemplateRow[];
    values: Record<string, StaffRow>;
    editable: boolean;
    onChange: (
        rowKey: string,
        field: 'men' | 'women',
        value: NullableNumber,
    ) => void;
}) {
    const totalMen = sumOrDash(rows.map((row) => values[row.key]?.men));
    const totalWomen = sumOrDash(rows.map((row) => values[row.key]?.women));
    const totalStaff = sumOrDash(
        rows.map((row) => combined(values[row.key]?.men, values[row.key]?.women)),
    );

    return (
        <ScrollTable label="Personnel enseignant du secondaire">
            <thead>
                <tr>
                    <th className={headerClass}>N° d’ordre</th>
                    <th className={headerClass}>Établissements</th>
                    <th className={headerClass}>Hommes</th>
                    <th className={headerClass}>Femmes</th>
                    <th className={headerClass}>Total</th>
                </tr>
            </thead>
            <tbody>
                {rows.map((row, index) => {
                    const rowValues = values[row.key];

                    return (
                        <tr key={row.key}>
                            <td className={`${numberClass} text-center`}>
                                {String(index + 1).padStart(2, '0')}
                            </td>
                            <th scope="row" className={rowHeaderClass}>
                                {row.label}
                            </th>
                            <NumericCell
                                value={rowValues?.men ?? null}
                                editable={editable}
                                ariaLabel={`${row.label} — Personnel enseignant hommes`}
                                onChange={(value) =>
                                    onChange(row.key, 'men', value)
                                }
                            />
                            <NumericCell
                                value={rowValues?.women ?? null}
                                editable={editable}
                                ariaLabel={`${row.label} — Personnel enseignant femmes`}
                                onChange={(value) =>
                                    onChange(row.key, 'women', value)
                                }
                            />
                            <td className={numberClass}>
                                {formatNumber(
                                    combined(rowValues?.men, rowValues?.women),
                                )}
                            </td>
                        </tr>
                    );
                })}
            </tbody>
            <tfoot>
                <tr>
                    <th colSpan={2} className={`${rowHeaderClass} ${totalClass}`}>
                        TOTAL
                    </th>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalMen)}
                    </td>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalWomen)}
                    </td>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalStaff)}
                    </td>
                </tr>
            </tfoot>
        </ScrollTable>
    );
}

export function ExamTable({
    rows,
    values,
    editable,
    onChange,
    tableLabel,
}: {
    rows: TemplateRow[];
    values: Record<string, ExamRow>;
    editable: boolean;
    onChange: (
        rowKey: string,
        field: keyof ExamRow,
        value: NullableNumber,
    ) => void;
    tableLabel: string;
}) {
    const totalPresentedBoys = sumOrDash(
        rows.map((row) => values[row.key]?.presented_boys),
    );
    const totalPresentedGirls = sumOrDash(
        rows.map((row) => values[row.key]?.presented_girls),
    );
    const totalPresented = sumOrDash(
        rows.map((row) =>
            combined(
                values[row.key]?.presented_boys,
                values[row.key]?.presented_girls,
            ),
        ),
    );
    const totalAdmittedBoys = sumOrDash(
        rows.map((row) => values[row.key]?.admitted_boys),
    );
    const totalAdmittedGirls = sumOrDash(
        rows.map((row) => values[row.key]?.admitted_girls),
    );
    const totalAdmitted = sumOrDash(
        rows.map((row) =>
            combined(
                values[row.key]?.admitted_boys,
                values[row.key]?.admitted_girls,
            ),
        ),
    );

    return (
        <ScrollTable label={tableLabel}>
            <thead>
                <tr>
                    <th rowSpan={2} className={headerClass}>
                        N° d’ordre
                    </th>
                    <th rowSpan={2} className={headerClass}>
                        Établissements
                    </th>
                    <th colSpan={3} className={headerClass}>
                        Nombre de candidats présentés
                    </th>
                    <th colSpan={3} className={headerClass}>
                        Nombre de candidats admis
                    </th>
                    <th rowSpan={2} className={headerClass}>
                        Taux de succès total
                    </th>
                </tr>
                <tr>
                    {[
                        'G',
                        'F',
                        'T',
                        'G',
                        'F',
                        'T',
                    ].map((label, index) => (
                        <th key={`${label}-${index}`} className={headerClass}>
                            {label}
                        </th>
                    ))}
                </tr>
            </thead>
            <tbody>
                {rows.map((row, index) => {
                    const rowValues = values[row.key];
                    const presentedTotal = sumOrDash([
                        rowValues?.presented_boys,
                        rowValues?.presented_girls,
                    ]);
                    const admittedTotal = sumOrDash([
                        rowValues?.admitted_boys,
                        rowValues?.admitted_girls,
                    ]);
                    const completePresented = sumIfComplete([
                        rowValues?.presented_boys,
                        rowValues?.presented_girls,
                    ]);
                    const completeAdmitted = sumIfComplete([
                        rowValues?.admitted_boys,
                        rowValues?.admitted_girls,
                    ]);

                    return (
                        <tr key={row.key}>
                            <td className={`${numberClass} text-center`}>
                                {index + 1}
                            </td>
                            <th scope="row" className={rowHeaderClass}>
                                {row.label}
                            </th>
                            <NumericCell
                                value={rowValues?.presented_boys ?? null}
                                editable={editable}
                                ariaLabel={`${row.label} — Candidats présentés garçons`}
                                onChange={(value) =>
                                    onChange(row.key, 'presented_boys', value)
                                }
                            />
                            <NumericCell
                                value={rowValues?.presented_girls ?? null}
                                editable={editable}
                                ariaLabel={`${row.label} — Candidats présentés filles`}
                                onChange={(value) =>
                                    onChange(row.key, 'presented_girls', value)
                                }
                            />
                            <td className={numberClass}>
                                {formatNumber(presentedTotal)}
                            </td>
                            <NumericCell
                                value={rowValues?.admitted_boys ?? null}
                                editable={editable}
                                ariaLabel={`${row.label} — Candidats admis garçons`}
                                onChange={(value) =>
                                    onChange(row.key, 'admitted_boys', value)
                                }
                            />
                            <NumericCell
                                value={rowValues?.admitted_girls ?? null}
                                editable={editable}
                                ariaLabel={`${row.label} — Candidats admis filles`}
                                onChange={(value) =>
                                    onChange(row.key, 'admitted_girls', value)
                                }
                            />
                            <td className={numberClass}>
                                {formatNumber(admittedTotal)}
                            </td>
                            <td className={numberClass}>
                                {formatRate(completeAdmitted, completePresented)}
                            </td>
                        </tr>
                    );
                })}
            </tbody>
            <tfoot>
                <tr>
                    <th colSpan={2} className={`${rowHeaderClass} ${totalClass}`}>
                        TOTAL
                    </th>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalPresentedBoys)}
                    </td>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalPresentedGirls)}
                    </td>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalPresented)}
                    </td>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalAdmittedBoys)}
                    </td>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalAdmittedGirls)}
                    </td>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatNumber(totalAdmitted)}
                    </td>
                    <td className={`${numberClass} ${totalClass}`}>
                        {formatRate(totalAdmitted, totalPresented)}
                    </td>
                </tr>
            </tfoot>
        </ScrollTable>
    );
}
