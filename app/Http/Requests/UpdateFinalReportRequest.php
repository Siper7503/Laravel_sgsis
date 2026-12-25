<?php

namespace App\Http\Requests;

use App\FinalReportDataValidator;
use App\Models\FinalReport;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class UpdateFinalReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $finalReport = $this->route('finalReport');

        if (! $finalReport instanceof FinalReport) {
            return false;
        }

        Gate::authorize('update', $finalReport);

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return FinalReportDataValidator::draftValidationRules();
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $data = $this->input('data', []);

                if (is_array($data)) {
                    FinalReportDataValidator::validateAllowedRows($data, $validator);
                }
            },
        ];
    }
}
