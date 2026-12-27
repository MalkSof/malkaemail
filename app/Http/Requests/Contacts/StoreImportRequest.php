<?php

namespace App\Http\Requests\Contacts;

class StoreImportRequest extends ContactsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        // The content is checked when reading it: type detection fails with valid CSV files.
        return ['file' => ['required', 'file', 'extensions:csv,txt', 'max:20480']];
    }
}
