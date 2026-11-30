<?php

namespace App\Http\Requests;

use App\AnnualReportType;
use App\Models\AnnualReportDeadline;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAnnualReportDeadlineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', AnnualReportDeadline::class) ?? false;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $agentFunctionScopeRules = [
            'required',
            Rule::in(['all_agents', 'proviseur', 'directeur_ecole']),
        ];
        $schoolYear = $this->input('school_year');
        $reportType = $this->input('report_type');

        if (is_string($schoolYear) && is_string($reportType)) {
            $agentFunctionScopeRules[] = Rule::unique('annual_report_deadlines', 'agent_function_scope')
                ->where('school_year', $schoolYear)
                ->where('report_type', $reportType);
        }

        return [
            'school_year' => ['required', 'string', 'regex:/^\d{4}-\d{4}$/'],
            'report_type' => ['required', Rule::enum(AnnualReportType::class)],
            'agent_function_scope' => $agentFunctionScopeRules,
            'due_at' => ['required', 'date_format:Y-m-d\\TH:i'],
            'is_active' => ['sometimes', 'boolean'],
            'is_submission_reopened' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('school_year')) {
                return;
            }

            [$startYear, $endYear] = array_map('intval', explode('-', $this->string('school_year')->toString()));

            if ($endYear !== $startYear + 1) {
                $validator->errors()->add('school_year', 'L’année scolaire doit couvrir deux années consécutives.');
            }
        }];
    }
}
