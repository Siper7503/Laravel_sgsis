<?php

namespace App\Http\Requests;

use App\Models\FinalReport;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ReviewFinalReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $finalReport = $this->route('finalReport');

        if (! $finalReport instanceof FinalReport) {
            return false;
        }

        Gate::authorize('reviewByDgss', $finalReport);

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', Rule::in(['approve', 'return'])],
            'comment' => ['required_if:decision,return', 'nullable', 'string', 'max:5000'],
        ];
    }
}
