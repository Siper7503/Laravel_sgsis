<?php

namespace App;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator as ValidatorFactory;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

final class FinalReportDataValidator
{
    /**
     * @return array<string, array<int, string>>
     */
    public static function draftValidationRules(): array
    {
        $rules = [
            'data' => ['required', 'array:'.implode(',', FinalReportSections::TOP_LEVEL_KEYS)],
            'data.primary_public' => ['sometimes', 'array'],
            'data.primary_public.*' => ['sometimes', 'array:'.implode(',', FinalReportSections::PRIMARY_FIELDS)],
            'data.primary_private' => ['sometimes', 'array'],
            'data.primary_private.*' => ['sometimes', 'array:'.implode(',', FinalReportSections::PRIMARY_FIELDS)],
            'data.building_facilities' => ['sometimes', 'array'],
            'data.building_facilities.*' => ['sometimes', 'array:'.implode(',', FinalReportSections::FACILITY_KEYS)],
            'data.building_facilities.*.*' => ['sometimes', 'array:public,private'],
            'data.cep_with_free' => ['sometimes', 'array'],
            'data.cep_with_free.*' => ['sometimes', 'array:'.implode(',', FinalReportSections::CEP_FIELDS)],
            'data.cep_without_free' => ['sometimes', 'array'],
            'data.cep_without_free.*' => ['sometimes', 'array:'.implode(',', FinalReportSections::CEP_FIELDS)],
            'data.cep_with_free_province_rate' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'data.cep_without_free_province_rate' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'data.secondary' => [
                'sometimes',
                'array:classes_open,first_cycle_enrollment,second_cycle_enrollment,teaching_staff,end_of_year_exams,bep',
            ],
            'data.secondary.classes_open' => ['sometimes', 'array'],
            'data.secondary.classes_open.*' => ['sometimes', 'array:'.implode(',', FinalReportSections::CLASS_LEVELS)],
            'data.secondary.first_cycle_enrollment' => ['sometimes', 'array'],
            'data.secondary.first_cycle_enrollment.*' => ['sometimes', 'array:'.implode(',', FinalReportSections::FIRST_CYCLE_LEVELS)],
            'data.secondary.first_cycle_enrollment.*.*' => ['sometimes', 'array:boys,girls'],
            'data.secondary.second_cycle_enrollment' => ['sometimes', 'array'],
            'data.secondary.second_cycle_enrollment.*' => ['sometimes', 'array:'.implode(',', FinalReportSections::SECOND_CYCLE_LEVELS)],
            'data.secondary.second_cycle_enrollment.*.*' => ['sometimes', 'array:boys,girls'],
            'data.secondary.teaching_staff' => ['sometimes', 'array'],
            'data.secondary.teaching_staff.*' => ['sometimes', 'array:men,women'],
            'data.secondary.end_of_year_exams' => ['sometimes', 'array'],
            'data.secondary.end_of_year_exams.*' => ['sometimes', 'array:'.implode(',', FinalReportSections::EXAM_FIELDS)],
            'data.secondary.bep' => ['sometimes', 'array'],
            'data.secondary.bep.*' => ['sometimes', 'array:'.implode(',', FinalReportSections::EXAM_FIELDS)],
        ];

        foreach (self::numericPaths() as $path) {
            $rules['data.'.$path] = ['sometimes', 'nullable', 'integer', 'min:0'];
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function validateAllowedRows(array $data, Validator $validator): void
    {
        $groups = [
            'primary_public' => array_keys(FinalReportSections::CEB_ROWS),
            'primary_private' => array_keys(FinalReportSections::CEB_ROWS),
            'building_facilities' => array_keys(FinalReportSections::CEB_ROWS),
            'cep_with_free' => array_keys(FinalReportSections::CEB_ROWS),
            'cep_without_free' => array_keys(FinalReportSections::CEB_ROWS),
            'secondary.classes_open' => array_keys(FinalReportSections::SECONDARY_ROWS),
            'secondary.first_cycle_enrollment' => array_keys(FinalReportSections::SECONDARY_ROWS),
            'secondary.second_cycle_enrollment' => array_keys(FinalReportSections::SECONDARY_ROWS),
            'secondary.teaching_staff' => array_keys(FinalReportSections::SECONDARY_ROWS),
            'secondary.end_of_year_exams' => array_keys(FinalReportSections::EXAM_ROWS),
            'secondary.bep' => array_keys(FinalReportSections::BEP_ROWS),
        ];

        foreach ($groups as $path => $allowedKeys) {
            $section = data_get($data, $path);

            if (! is_array($section)) {
                continue;
            }

            $unknownKeys = array_diff(array_keys($section), $allowedKeys);

            if ($unknownKeys !== []) {
                $validator->errors()->add(
                    'data.'.$path,
                    'Certaines lignes du rapport final ne correspondent pas au modèle officiel.',
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        $normalized = [];

        foreach (self::numericPaths() as $path) {
            if (! Arr::has($data, $path)) {
                continue;
            }

            $value = data_get($data, $path);

            if ($value === null || $value === '') {
                data_set($normalized, $path, null);

                continue;
            }

            if (is_numeric($value)) {
                data_set($normalized, $path, max(0, (int) $value));
            }
        }

        foreach (FinalReportSections::RATE_FIELDS as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $value = $data[$field];
            $normalized[$field] = $value === null || $value === ''
                ? null
                : (float) $value;
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function validateDraft(array $data): array
    {
        /** @var Validator $validator */
        $validator = ValidatorFactory::make(['data' => $data], self::draftValidationRules());

        $validator->after(function (Validator $validator) use ($data): void {
            self::validateAllowedRows($data, $validator);
        });

        $validator->validate();

        return self::normalize($data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, array<int, string>>
     */
    public static function submissionErrors(array $data): array
    {
        $missing = 0;
        $invalid = 0;

        foreach (self::numericPaths() as $path) {
            $value = data_get($data, $path);

            if ($value === null) {
                $missing++;

                continue;
            }

            if (! is_int($value) || $value < 0) {
                $invalid++;
            }
        }

        foreach (FinalReportSections::RATE_FIELDS as $field) {
            $value = $data[$field] ?? null;

            if ($value === null) {
                $missing++;

                continue;
            }

            if (! is_numeric($value) || (float) $value < 0 || (float) $value > 100) {
                $invalid++;
            }
        }

        $errors = [];

        if ($missing > 0) {
            $errors['data'][] = "Le rapport final est incomplet : {$missing} valeur(s) restent à renseigner avant sa transmission à la DGSS.";
        }

        if ($invalid > 0) {
            $errors['data'][] = "Le rapport final contient {$invalid} valeur(s) invalide(s). Vérifiez les nombres saisis.";
        }

        return $errors;
    }

    /**
     * @return array<int, string>
     */
    public static function numericPaths(): array
    {
        $paths = [];

        foreach (array_keys(FinalReportSections::CEB_ROWS) as $ceb) {
            foreach (FinalReportSections::PRIMARY_FIELDS as $field) {
                $paths[] = "primary_public.{$ceb}.{$field}";
                $paths[] = "primary_private.{$ceb}.{$field}";
            }

            foreach (FinalReportSections::FACILITY_KEYS as $facility) {
                $paths[] = "building_facilities.{$ceb}.{$facility}.public";
                $paths[] = "building_facilities.{$ceb}.{$facility}.private";
            }

            foreach (FinalReportSections::CEP_FIELDS as $field) {
                $paths[] = "cep_with_free.{$ceb}.{$field}";
                $paths[] = "cep_without_free.{$ceb}.{$field}";
            }
        }

        foreach (array_keys(FinalReportSections::SECONDARY_ROWS) as $establishment) {
            foreach (FinalReportSections::CLASS_LEVELS as $level) {
                $paths[] = "secondary.classes_open.{$establishment}.{$level}";
            }

            foreach (FinalReportSections::FIRST_CYCLE_LEVELS as $level) {
                $paths[] = "secondary.first_cycle_enrollment.{$establishment}.{$level}.boys";
                $paths[] = "secondary.first_cycle_enrollment.{$establishment}.{$level}.girls";
            }

            foreach (FinalReportSections::SECOND_CYCLE_LEVELS as $level) {
                $paths[] = "secondary.second_cycle_enrollment.{$establishment}.{$level}.boys";
                $paths[] = "secondary.second_cycle_enrollment.{$establishment}.{$level}.girls";
            }

            $paths[] = "secondary.teaching_staff.{$establishment}.men";
            $paths[] = "secondary.teaching_staff.{$establishment}.women";
        }

        foreach (array_keys(FinalReportSections::EXAM_ROWS) as $establishment) {
            foreach (FinalReportSections::EXAM_FIELDS as $field) {
                $paths[] = "secondary.end_of_year_exams.{$establishment}.{$field}";
            }
        }

        foreach (array_keys(FinalReportSections::BEP_ROWS) as $establishment) {
            foreach (FinalReportSections::EXAM_FIELDS as $field) {
                $paths[] = "secondary.bep.{$establishment}.{$field}";
            }
        }

        return $paths;
    }
}
