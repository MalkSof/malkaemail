<?php

namespace App\Http\Requests\Content;

class PreviewEmailRequest extends ContentRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mjml' => self::MJML_RULES,
            'subject' => ['nullable', 'string', 'max:200'],
            'preheader' => ['nullable', 'string', 'max:200'],
        ];
    }
}
