<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAccountRecoveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'requester_name' => ['required', 'string', 'max:255'],
            'account_email' => ['required', 'email', 'max:255'],
            'contact_email' => [
                'required',
                'email',
                'max:255',
                Rule::notIn([strtolower(trim((string) $this->input('account_email')))]),
            ],
            'reason' => ['required', 'string', 'min:10', 'max:4000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'requester_name' => trim((string) $this->input('requester_name')),
            'account_email' => strtolower(trim((string) $this->input('account_email'))),
            'contact_email' => strtolower(trim((string) $this->input('contact_email'))),
        ]);
    }
}
