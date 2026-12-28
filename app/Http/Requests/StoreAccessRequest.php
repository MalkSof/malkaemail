<?php

namespace App\Http\Requests;

use App\Http\Controllers\LandingController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Public on purpose: it is the form of the public page. */
class StoreAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return LandingController::takesRequests();
    }

    protected function prepareForValidation(): void
    {
        // The errors go in the language of the page, not in that of the browser.
        $locale = $this->input('locale') === 'en' ? 'en' : 'es';
        app()->setLocale($locale);
        $this->merge(['locale' => $locale, 'email' => mb_strtolower(trim($this->string('email')->toString()))]);
        $this->redirect = LandingController::url($locale).'#access';
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'company' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'message' => ['nullable', 'string', 'max:1000'],
            'locale' => ['required', Rule::in(['es', 'en'])],
            // Hidden from people: only robots fill it.
            'website' => ['nullable', 'prohibited'],
        ];
    }
}
