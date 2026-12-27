<?php

namespace App\Http\Requests\Content;

use App\Models\Media;
use Closure;

class StoreMediaRequest extends ContentRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'mimes:jpg,jpeg,png,gif,webp', 'max:8192', function (string $attribute, mixed $value, Closure $fail): void {
            if (Media::sum('bytes') >= config()->integer('malka.max_media_mb') * 1024 * 1024) {
                $fail(__('You used all the space for images.'));
            }
        }]];
    }
}
