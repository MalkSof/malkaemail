<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Also checked by EnsureAdministrator, with two-factor authentication.
        return $this->user()?->is_admin === true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['required', 'in:active,suspended'],
            'reason' => ['required_if:status,suspended', 'nullable', 'string', 'max:200'],
            'daily_limit' => ['nullable', 'integer', 'min:0', 'max:2000000000'],
        ];
    }
}
