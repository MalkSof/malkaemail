<?php

namespace App\Http\Requests\Contacts;

class BulkContactsRequest extends ContactsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'action' => ['required', 'in:add_list,remove_list,add_tag,remove_tag,delete'],
            'contacts' => ['required', 'array', 'max:100'],
            'contacts.*' => ['integer', 'min:1', 'max:'.PHP_INT_MAX],
            'target' => match ($this->input('action')) {
                'add_list', 'remove_list' => ['required', 'integer', $this->ownId('contact_lists')],
                'add_tag', 'remove_tag' => ['required', 'integer', $this->ownId('tags')],
                default => ['nullable'],
            },
        ];
    }
}
