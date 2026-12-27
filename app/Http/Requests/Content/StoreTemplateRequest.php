<?php

namespace App\Http\Requests\Content;

use App\Email\Starters;
use App\Models\Template;
use Closure;
use Illuminate\Validation\Rule;

class StoreTemplateRequest extends ContentRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', function (string $attribute, mixed $value, Closure $fail): void {
                if (Template::count() >= 500) {
                    $fail(__('You reached the maximum of :max.', ['max' => 500]));
                }
            }],
            'starter' => ['required', Rule::in(Starters::NAMES)],
        ];
    }
}
