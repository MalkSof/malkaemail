<?php

namespace App\Http\Requests\Content;

use App\Email\CompiledEmail;
use App\Email\EmailCompiler;
use App\Email\InvalidDesign;
use App\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/** Base of the requests that change templates, images and campaigns. */
abstract class ContentRequest extends FormRequest
{
    /** Enough for a very long email. */
    protected const MJML_RULES = ['required', 'string', 'max:500000'];

    public function authorize(): bool
    {
        return $this->user()->can('manageContent', $this->route('current_team'));
    }

    /** @throws ValidationException */
    public function compile(?string $preheader = null): CompiledEmail
    {
        /** @var Team $team */
        $team = $this->route('current_team');

        try {
            return app(EmailCompiler::class)->compile($this->validated('mjml'), $team, app()->getLocale(), $preheader);
        } catch (InvalidDesign $e) {
            throw ValidationException::withMessages(['mjml' => $e->getMessage()]);
        }
    }
}
