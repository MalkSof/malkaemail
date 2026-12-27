<?php

namespace App\Http\Requests\Contacts;

use Illuminate\Foundation\Http\FormRequest;

class FilterContactsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewContacts', $this->route('current_team'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $id = ['nullable', 'integer', 'min:1', 'max:'.PHP_INT_MAX];

        return [
            'q' => ['nullable', 'string', 'max:100'],
            'list' => $id,
            'tag' => $id,
            'segment' => $id,
            'status' => ['nullable', 'in:active,suppressed'],
        ];
    }
}
