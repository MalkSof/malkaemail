<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Public on purpose: anybody who received an email can use it. */
class StoreAbuseReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'email' => ['nullable', 'email:rfc', 'max:254'],
            'reference' => ['nullable', 'string', 'max:62'],
            // Hidden from people: only robots fill it.
            'website' => ['nullable', 'prohibited'],
        ];
    }
}
