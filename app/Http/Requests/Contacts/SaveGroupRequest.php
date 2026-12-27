<?php

namespace App\Http\Requests\Contacts;

/** Lists and tags. The route says which one. */
class SaveGroupRequest extends ContactsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $table = $this->route('kind') === 'tags' ? 'tags' : 'contact_lists';
        $id = $this->route('group');

        return ['name' => [
            ...$this->nameRules($table, $id === null ? null : (int) $id),
            ...($id === null ? [$this->limit($table, 500)] : []),
        ]];
    }
}
