<?php

namespace App\Http\Requests\Contacts;

use App\Models\CustomField;
use App\Models\Import;
use Illuminate\Validation\Validator;

class StartImportRequest extends ContactsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mapping' => ['required', 'array', 'max:100'],
            'mapping.*' => ['nullable', 'string', 'max:60'],
            'list' => ['nullable', 'integer', $this->ownId('contact_lists')],
            'tag' => ['nullable', 'integer', $this->ownId('tags')],
            'date_order' => ['required', 'in:dmy,mdy'],
            'update_existing' => ['boolean'],
            'consent' => ['accepted'],
            'consent_evidence' => ['required', 'string', 'max:1000'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $mapping = $this->mapping();
            $targets = array_diff($mapping, ['new']);
            $allowed = ['email', 'first_name', 'last_name', ...CustomField::pluck('key')->map(fn (string $key) => "field:{$key}")];
            /** @var Import $import */
            $import = $this->route('import');

            /** @var string|null $error */
            $error = match (true) {
                ! in_array('email', $mapping, true) => __('Choose the column with the email.'),
                count($targets) !== count(array_unique($targets)) => __('Two columns cannot go to the same place.'),
                array_diff($targets, $allowed) !== [], array_diff_key($mapping, $import->columns) !== [] => __('Choose a valid destination for each column.'),
                default => null,
            };

            if ($error !== null) {
                $validator->errors()->add('mapping', $error);
            }
        }];
    }

    /** @return array<int, string> Without ignored columns */
    public function mapping(): array
    {
        return array_filter($this->array('mapping'), fn (mixed $target) => is_string($target) && $target !== '');
    }
}
