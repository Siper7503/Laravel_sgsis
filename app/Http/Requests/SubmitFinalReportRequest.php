<?php

namespace App\Http\Requests;

use App\Models\FinalReport;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SubmitFinalReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $finalReport = $this->route('finalReport');

        if (! $finalReport instanceof FinalReport) {
            return false;
        }

        Gate::authorize('submit', $finalReport);

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }
}
