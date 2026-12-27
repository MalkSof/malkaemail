<?php

namespace App\Http\Requests\Campaigns;

use App\Email\Starters;
use App\Models\Template;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageCampaigns', $this->route('current_team'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            // A starter design or the id of a template of the company.
            'design' => ['required', 'string', Rule::in([...Starters::NAMES, ...Template::pluck('id')->map(strval(...))])],
        ];
    }

    public function mjml(): string
    {
        $design = $this->validated('design');

        return ctype_digit($design)
            ? Template::findOrFail($design)->mjml
            : Starters::mjml($design, app()->getLocale());
    }
}
