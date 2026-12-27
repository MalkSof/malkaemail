<?php

namespace App\Http\Requests\Content;

class UpdateTemplateRequest extends ContentRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'mjml' => self::MJML_RULES,
        ];
    }
}
