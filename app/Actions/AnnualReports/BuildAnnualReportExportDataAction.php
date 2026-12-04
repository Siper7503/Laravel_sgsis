<?php

namespace App\Actions\AnnualReports;

use App\EtablissementType;

class BuildAnnualReportExportDataAction
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function handle(array $data, EtablissementType $etablissementType): array
    {
        $data = $this->addEdiTotals($data, $etablissementType);
        if ($etablissementType === EtablissementType::Secondaire) {
            $data = $this->addSecondaryTeachingStaffTotals($data);
            $data = $this->addSecondaryAdministrationTotals($data);
            $data = $this->addSecondarySpecificStaffTotals($data);
            $data = $this->addSecondarySupportStaffTotals($data);
        }

        $enrollment = $data['effectifs_eleves'] ?? null;

        if (! is_array($enrollment)) {
            return $data;
        }

        if ($etablissementType === EtablissementType::Primaire) {
            $data['effectifs_eleves']['totaux'] = $this->totalsForRows(
                $enrollment['niveaux'] ?? [],
                'classes_pedagogiques',
                true,
            );

            return $data;
        }

        $postPrimary = $this->totalsForRows($enrollment['post_primaire'] ?? [], 'nombre_classes');
        $secondary = $this->totalsForRows($enrollment['secondaire'] ?? [], 'nombre_classes');

        $data['effectifs_eleves']['totaux'] = [
            'post_primaire' => $postPrimary,
            'secondaire' => $secondary,
            'total' => $this->combineTotals($postPrimary, $secondary),
        ];

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function addSecondarySupportStaffTotals(array $data): array
    {
        $staff = $data['personnels_appui_soutien'] ?? null;
        if (! is_array($staff)) {
            return $data;
        }

        foreach (['public', 'prive'] as $category) {
            $employmentRows = $staff[$category] ?? null;
            if (! is_array($employmentRows)) {
                continue;
            }

            $totalsByStatus = [];
            foreach ($employmentRows as $status => $jobs) {
                if (! is_array($jobs)) {
                    continue;
                }

                $jobTotals = [];
                foreach ($jobs as $job => $counts) {
                    if ($job === 'autres' && is_array($counts) && array_is_list($counts)) {
                        $otherJobTotals = [];
                        foreach ($counts as $otherJob) {
                            if (is_array($otherJob)) {
                                $otherJobTotals[] = $this->genderTotals($otherJob);
                            }
                        }
                        $jobTotals[(string) $job] = $this->sumGenderTotals($otherJobTotals);

                        continue;
                    }

                    if (is_array($counts)) {
                        $jobTotals[(string) $job] = $this->genderTotals($counts);
                    }
                }

                $jobTotals['total'] = $this->sumGenderTotals(array_values($jobTotals));
                $totalsByStatus[(string) $status] = $jobTotals;
            }

            $totalsByCategory = [];
            foreach ($totalsByStatus as $jobTotals) {
                foreach ($jobTotals as $job => $counts) {
                    if ($job === 'total') {
                        continue;
                    }

                    $totalsByCategory[$job][] = $counts;
                }
            }

            foreach ($totalsByCategory as $job => $jobTotals) {
                $totalsByCategory[$job] = $this->sumGenderTotals($jobTotals);
            }
            $totalsByCategory['total'] = $this->sumGenderTotals(array_values($totalsByCategory));

            $data['personnels_appui_soutien']['totaux'][$category] = [
                ...$totalsByStatus,
                'total' => $totalsByCategory,
            ];
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function addSecondarySpecificStaffTotals(array $data): array
    {
        $staff = $data['personnels_specifiques'] ?? null;
        if (! is_array($staff)) {
            return $data;
        }

        foreach (['public', 'prive'] as $category) {
            $countsByType = $staff[$category] ?? null;
            if (! is_array($countsByType)) {
                continue;
            }

            $totals = [];
            foreach ($countsByType as $staffType => $counts) {
                if (is_array($counts)) {
                    $totals[(string) $staffType] = $this->genderTotals($counts);
                }
            }

            $totals['total'] = $this->sumGenderTotals(array_values($totals));
            $data['personnels_specifiques']['totaux'][$category] = $totals;
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function addSecondaryAdministrationTotals(array $data): array
    {
        $staff = $data['personnel_administration'] ?? null;
        if (! is_array($staff)) {
            return $data;
        }

        $statusesByCategory = [
            'public' => ['fonctionnaire', 'snd', 'cooperant', 'benevole', 'contractuel_etablissement', 'autres'],
            'prive' => ['permanent', 'cooperant', 'benevole', 'contractuel_etablissement', 'autres'],
        ];

        foreach ($statusesByCategory as $category => $statuses) {
            $rows = $staff[$category] ?? null;
            if (! is_array($rows) || ! array_is_list($rows)) {
                continue;
            }

            foreach ($rows as $index => $row) {
                if (! is_array($row)) {
                    continue;
                }

                $row['totaux_calcules'] = $this->administrationRowTotals($row, $statuses);
                $rows[$index] = $row;
            }

            $data['personnel_administration'][$category] = $rows;
            $data['personnel_administration']['totaux'][$category] = $this->administrationTotals($rows, $statuses);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $statuses
     * @return array<string, mixed>
     */
    private function administrationRowTotals(array $row, array $statuses): array
    {
        $totals = [];
        foreach ($statuses as $status) {
            $counts = is_array($row[$status] ?? null) ? $row[$status] : [];
            $totals[$status] = $this->genderTotals($counts);
        }

        $totals['total_pourvu'] = $this->sumGenderTotals(array_values($totals));
        $totals['postes_a_pourvoir'] = $this->countValue($row['postes_a_pourvoir'] ?? null);

        return $totals;
    }

    /**
     * @param  array<int, mixed>  $rows
     * @param  list<string>  $statuses
     * @return array<string, mixed>
     */
    private function administrationTotals(array $rows, array $statuses): array
    {
        $computedRows = [];
        foreach ($rows as $row) {
            $computed = is_array($row) ? ($row['totaux_calcules'] ?? null) : null;
            if (is_array($computed)) {
                $computedRows[] = $computed;
            }
        }

        $totals = [];
        foreach ($statuses as $status) {
            $totals[$status] = $this->sumComputedGenderRows($computedRows, $status);
        }

        $totals['total_pourvu'] = $this->sumGenderTotals(array_values($totals));
        $totals['postes_a_pourvoir'] = $this->sumRows($computedRows, 'postes_a_pourvoir');

        return $totals;
    }

    /**
     * @param  array<string, mixed>  $counts
     * @return array{femmes: int|null, hommes: int|null, total: int|null}
     */
    private function genderTotals(array $counts): array
    {
        $women = $this->countValue($counts['femmes'] ?? null);
        $men = $this->countValue($counts['hommes'] ?? null);

        return [
            'femmes' => $women,
            'hommes' => $men,
            'total' => $this->sumNullableValues([$women, $men]),
        ];
    }

    /**
     * @param  array<int, mixed>  $totals
     * @return array{femmes: int|null, hommes: int|null, total: int|null}
     */
    private function sumGenderTotals(array $totals): array
    {
        $validTotals = array_values(array_filter($totals, 'is_array'));

        return [
            'femmes' => $this->sumRows($validTotals, 'femmes'),
            'hommes' => $this->sumRows($validTotals, 'hommes'),
            'total' => $this->sumRows($validTotals, 'total'),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{femmes: int|null, hommes: int|null, total: int|null}
     */
    private function sumComputedGenderRows(array $rows, string $key): array
    {
        $genderRows = [];
        foreach ($rows as $row) {
            $counts = $row[$key] ?? null;
            if (is_array($counts)) {
                $genderRows[] = $counts;
            }
        }

        return $this->sumGenderTotals($genderRows);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function addSecondaryTeachingStaffTotals(array $data): array
    {
        $staff = $data['personnel_enseignant'] ?? null;
        if (! is_array($staff)) {
            return $data;
        }

        $allRows = [];
        foreach (['public', 'prive'] as $category) {
            $rows = $staff[$category] ?? null;
            if (! is_array($rows) || ! array_is_list($rows)) {
                continue;
            }

            foreach ($rows as $index => $row) {
                if (! is_array($row)) {
                    continue;
                }

                $row['totaux_calcules'] = $this->secondaryTeacherRowTotals($row);
                $rows[$index] = $row;
                $allRows[] = $row;
            }

            $data['personnel_enseignant'][$category] = $rows;
            $data['personnel_enseignant']['totaux'][$category] = $this->secondaryTeacherTotals($rows);
        }

        $data['personnel_enseignant']['totaux']['total'] = $this->secondaryTeacherTotals($allRows);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{
     *     permanents: array{femmes: int|null, hommes: int|null, total: int|null},
     *     non_permanents: array{femmes: int|null, hommes: int|null, total: int|null},
     *     vacataires: array{femmes: int|null, hommes: int|null, total: int|null},
     *     total_pourvu: array{femmes: int|null, hommes: int|null, total: int|null},
     *     postes_a_pourvoir: int|null
     * }
     */
    private function secondaryTeacherRowTotals(array $row): array
    {
        $permanents = $this->teacherStatusCounts($row, 'permanents');
        $nonPermanents = $this->teacherStatusCounts($row, 'non_permanents');
        $vacataires = $this->teacherStatusCounts($row, 'vacataires');

        return [
            'permanents' => $permanents,
            'non_permanents' => $nonPermanents,
            'vacataires' => $vacataires,
            'total_pourvu' => [
                'femmes' => $this->sumNullableValues([
                    $permanents['femmes'],
                    $nonPermanents['femmes'],
                    $vacataires['femmes'],
                ]),
                'hommes' => $this->sumNullableValues([
                    $permanents['hommes'],
                    $nonPermanents['hommes'],
                    $vacataires['hommes'],
                ]),
                'total' => $this->sumNullableValues([
                    $permanents['total'],
                    $nonPermanents['total'],
                    $vacataires['total'],
                ]),
            ],
            'postes_a_pourvoir' => $this->countValue($row['postes_a_pourvoir'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{femmes: int|null, hommes: int|null, total: int|null}
     */
    private function teacherStatusCounts(array $row, string $status): array
    {
        $women = $this->nestedCount($row, $status, 'femmes');
        $men = $this->nestedCount($row, $status, 'hommes');

        return [
            'femmes' => $women,
            'hommes' => $men,
            'total' => $this->sumNullableValues([$women, $men]),
        ];
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array{
     *     permanents: array{femmes: int|null, hommes: int|null, total: int|null},
     *     non_permanents: array{femmes: int|null, hommes: int|null, total: int|null},
     *     vacataires: array{femmes: int|null, hommes: int|null, total: int|null},
     *     total_pourvu: array{femmes: int|null, hommes: int|null, total: int|null},
     *     postes_a_pourvoir: int|null
     * }
     */
    private function secondaryTeacherTotals(array $rows): array
    {
        /** @var array<int, array<string, mixed>> $enrichedRows */
        $enrichedRows = [];
        foreach ($rows as $row) {
            $computedTotals = is_array($row) ? ($row['totaux_calcules'] ?? null) : null;
            if (is_array($computedTotals)) {
                $enrichedRows[] = $computedTotals;
            }
        }

        $permanents = $this->aggregateTeacherStatus($enrichedRows, 'permanents');
        $nonPermanents = $this->aggregateTeacherStatus($enrichedRows, 'non_permanents');
        $vacataires = $this->aggregateTeacherStatus($enrichedRows, 'vacataires');

        return [
            'permanents' => $permanents,
            'non_permanents' => $nonPermanents,
            'vacataires' => $vacataires,
            'total_pourvu' => [
                'femmes' => $this->sumNullableValues([
                    $permanents['femmes'],
                    $nonPermanents['femmes'],
                    $vacataires['femmes'],
                ]),
                'hommes' => $this->sumNullableValues([
                    $permanents['hommes'],
                    $nonPermanents['hommes'],
                    $vacataires['hommes'],
                ]),
                'total' => $this->sumNullableValues([
                    $permanents['total'],
                    $nonPermanents['total'],
                    $vacataires['total'],
                ]),
            ],
            'postes_a_pourvoir' => $this->sumNullableValues(array_map(
                fn (array $row): ?int => $this->countValue($row['postes_a_pourvoir'] ?? null),
                $enrichedRows,
            )),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{femmes: int|null, hommes: int|null, total: int|null}
     */
    private function aggregateTeacherStatus(array $rows, string $status): array
    {
        $women = $this->sumNullableValues(array_map(
            fn (array $row): ?int => $this->nestedCount($row, $status, 'femmes'),
            $rows,
        ));
        $men = $this->sumNullableValues(array_map(
            fn (array $row): ?int => $this->nestedCount($row, $status, 'hommes'),
            $rows,
        ));

        return [
            'femmes' => $women,
            'hommes' => $men,
            'total' => $this->sumNullableValues([$women, $men]),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function nestedCount(array $row, string $group, string $key): ?int
    {
        $counts = $row[$group] ?? null;

        return is_array($counts) ? $this->countValue($counts[$key] ?? null) : null;
    }

    private function countValue(mixed $value): ?int
    {
        $count = filter_var($value, FILTER_VALIDATE_INT);

        return $count === false || $count < 0 ? null : $count;
    }

    /**
     * @param  array<int, int|null>  $values
     */
    private function sumNullableValues(array $values): ?int
    {
        $total = 0;
        foreach ($values as $value) {
            if ($value === null) {
                return null;
            }

            $total += $value;
        }

        return $total;
    }

    /**
     * @return array<string, int|null>
     */
    private function totalsForRows(mixed $rows, string $classCountKey, bool $includeClassrooms = false): array
    {
        $totals = [
            'classes' => $this->sumRows($rows, $classCountKey),
            'filles' => $this->sumRows($rows, 'filles'),
            'garcons' => $this->sumRows($rows, 'garcons'),
        ];
        $totals['eleves'] = $totals['filles'] === null || $totals['garcons'] === null
            ? null
            : $totals['filles'] + $totals['garcons'];

        if ($includeClassrooms) {
            $totals['salles_classe'] = $this->sumRows($rows, 'salles_classe');
        }

        return $totals;
    }

    /**
     * @param  array<string, int|null>  $first
     * @param  array<string, int|null>  $second
     * @param  list<string>  $keys
     * @return array<string, int|null>
     */
    private function combineTotals(array $first, array $second, array $keys = ['classes', 'filles', 'garcons', 'eleves']): array
    {
        $totals = [];
        foreach ($keys as $key) {
            $totals[$key] = $first[$key] === null || $second[$key] === null
                ? null
                : $first[$key] + $second[$key];
        }

        return $totals;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function addEdiTotals(array $data, EtablissementType $etablissementType): array
    {
        $edi = $data['effectifs_edi'] ?? null;
        if (! is_array($edi)) {
            return $data;
        }

        if ($etablissementType === EtablissementType::Primaire) {
            $data['effectifs_edi']['totaux'] = $this->studentTotalsForRows($edi['niveaux'] ?? []);

            return $data;
        }

        $postPrimary = $this->studentTotalsForRows($edi['post_primaire'] ?? []);
        $secondary = $this->studentTotalsForRows($edi['secondaire'] ?? []);

        $data['effectifs_edi']['totaux'] = [
            'post_primaire' => $postPrimary,
            'secondaire' => $secondary,
            'total' => $this->combineTotals($postPrimary, $secondary, ['filles', 'garcons', 'eleves']),
        ];

        return $data;
    }

    /**
     * @return array<string, int|null>
     */
    private function studentTotalsForRows(mixed $rows): array
    {
        $totals = [
            'filles' => $this->sumRows($rows, 'filles'),
            'garcons' => $this->sumRows($rows, 'garcons'),
        ];
        $totals['eleves'] = $totals['filles'] === null || $totals['garcons'] === null
            ? null
            : $totals['filles'] + $totals['garcons'];

        return $totals;
    }

    private function sumRows(mixed $rows, string $key): ?int
    {
        if (! is_array($rows) || ! array_is_list($rows)) {
            return null;
        }

        $total = 0;
        foreach ($rows as $row) {
            if (! is_array($row) || ! array_key_exists($key, $row)) {
                return null;
            }

            $value = filter_var($row[$key], FILTER_VALIDATE_INT);
            if ($value === false || $value < 0) {
                return null;
            }

            $total += $value;
        }

        return $total;
    }
}
