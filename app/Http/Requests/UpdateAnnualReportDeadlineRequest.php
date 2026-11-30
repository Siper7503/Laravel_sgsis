<?php

namespace App\Http\Requests;

use App\Models\AnnualReportDeadline;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAnnualReportDeadlineRequest extends FormRequest
{
    public function authorize(): bool
    {
        $deadline = $this->route('annualReportDeadline');

        return $deadline instanceof AnnualReportDeadline
            && ($this->user()?->can('update', $deadline) ?? false);
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'due_at' => ['required_without_all:is_active,is_submission_reopened', 'date_format:Y-m-d\\TH:i'],
            'is_active' => ['required_without_all:due_at,is_submission_reopened', 'boolean'],
            'is_submission_reopened' => ['required_without_all:due_at,is_active', 'boolean'],
        ];
    }
}
