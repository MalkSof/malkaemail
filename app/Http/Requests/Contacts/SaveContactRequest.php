<?php

namespace App\Http\Requests\Contacts;

use App\Contacts\EmailAddress;
use App\Contacts\Suppressions;
use App\Models\Contact;
use App\Models\CustomField;
use Illuminate\Validation\Validator;

class SaveContactRequest extends ContactsRequest
{
    /** @var array<string, string|int|float|bool> */
    private array $fieldValues = [];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // The email and its consent are only set when creating.
            ...($this->route('contact') !== null ? [] : [
                'email' => ['required', 'string', 'max:254'],
                'consent' => ['accepted'],
                'consent_evidence' => ['required', 'string', 'max:500'],
            ]),
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'fields' => ['nullable', 'array'],
            'fields.*' => ['nullable', 'string', 'max:500'],
            'lists' => ['nullable', 'array', 'max:500'],
            'lists.*' => ['integer', $this->ownId('contact_lists')],
            'tags' => ['nullable', 'array', 'max:500'],
            'tags.*' => ['integer', $this->ownId('tags')],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->route('contact') === null) {
                $this->checkEmail($validator);
            }

            foreach (CustomField::all() as $field) {
                $value = trim((string) $this->input("fields.{$field->key}"));

                if ($value === '') {
                    continue;
                }

                $parsed = $field->type->parse($value);

                if ($parsed === null) {
                    $validator->errors()->add("fields.{$field->key}", __('Invalid value in ":field"', ['field' => $field->name]));
                } else {
                    $this->fieldValues[$field->key] = $parsed;
                }
            }
        }];
    }

    public function email(): string
    {
        return (string) EmailAddress::normalize($this->string('email')->value());
    }

    /** @return array{first_name: string|null, last_name: string|null, fields: array<string, string|int|float|bool>} */
    public function attributesToSave(): array
    {
        return [
            'first_name' => $this->validated('first_name'),
            'last_name' => $this->validated('last_name'),
            'fields' => $this->fieldValues,
        ];
    }

    private function checkEmail(Validator $validator): void
    {
        $email = $this->email();

        /** @var string|null $error */
        $error = match (true) {
            $email === '' => __('Enter a valid email address.'),
            app(Suppressions::class)->has($email) => __('This address is unsubscribed or blocked.'),
            Contact::where('email', $email)->exists() => __('You already have this contact.'),
            default => null,
        };

        if ($error !== null) {
            $validator->errors()->add('email', $error);
        }
    }
}
