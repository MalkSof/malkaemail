<?php

namespace App\Http\Requests\Contacts;

use App\Enums\CustomFieldType;
use App\Models\CustomField;
use Closure;
use Illuminate\Validation\Rule;

class SaveCustomFieldRequest extends ContactsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $field = $this->route('field');

        if ($field instanceof CustomField) {
            return ['name' => $this->nameRules('custom_fields', $field->id)];
        }

        return [
            'name' => [...$this->nameRules('custom_fields'), $this->limit('custom_fields', 50), function (string $attribute, mixed $value, Closure $fail): void {
                $key = CustomField::keyFor((string) $value);

                if ($key === '' || CustomField::where('key', $key)->exists()) {
                    $fail(__('Choose another name.'));
                }
            }],
            'type' => ['required', Rule::enum(CustomFieldType::class)],
        ];
    }
}
