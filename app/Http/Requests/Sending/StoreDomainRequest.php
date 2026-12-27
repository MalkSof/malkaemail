<?php

namespace App\Http\Requests\Sending;

use App\Models\SendingDomain;
use App\Tenancy\TeamContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreDomainRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageSending', $this->route('team'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => [
                'required', 'string', 'max:200',
                'regex:/\A([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]([a-z0-9-]{0,61}[a-z0-9])\z/',
                Rule::unique('sending_domains')->where('team_id', app(TeamContext::class)->id()),
            ],
            'dkim_selector' => ['nullable', 'string', 'max:63', 'regex:/\A[a-z0-9]([a-z0-9._-]*[a-z0-9])?\z/i'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (SendingDomain::count() >= config('malka.max_domains')) {
                $validator->errors()->add('name', __('You reached the maximum number of domains.'));
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        if (! is_string($this->input('name'))) {
            return;
        }

        $name = rtrim(mb_strtolower(trim($this->input('name'))), '.');
        $ascii = $name === '' ? false : idn_to_ascii($name);

        $this->merge(['name' => $ascii === false ? $name : $ascii]);
    }
}
