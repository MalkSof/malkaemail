<?php

namespace App\Http\Requests\Campaigns;

use App\Campaigns\Audience;
use App\Contacts\EmailAddress;
use App\Http\Requests\Content\ContentRequest;
use App\Models\SendingDomain;
use Closure;
use Illuminate\Validation\Rule;

/** Drafts can be saved incomplete. What is missing is checked when sending. */
class UpdateCampaignRequest extends ContentRequest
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
            'subject' => ['nullable', 'string', 'max:200'],
            'preheader' => ['nullable', 'string', 'max:200'],
            'from_name' => ['nullable', 'string', 'max:100'],
            'from_email' => ['nullable', 'string', 'max:254', function (string $attribute, string $value, Closure $fail): void {
                $domain = substr((string) strrchr($value, '@'), 1);

                if (EmailAddress::normalize($value) === null || ! SendingDomain::whereNotNull('verified_at')->where('name', $domain)->exists()) {
                    $fail(__('Use an address of one of your verified domains.'));
                }
            }],
            'reply_to' => ['nullable', 'string', 'email:rfc', 'max:254'],
            'audience_type' => ['nullable', Rule::in(Audience::TYPES)],
            'audience_id' => ['nullable', 'integer', 'required_if:audience_type,list,tag,segment', function (string $attribute, mixed $value, Closure $fail): void {
                if (! app(Audience::class)->exists($this->string('audience_type')->toString(), (int) $value)) {
                    $fail(__('Choose who receives it.'));
                }
            }],
            'mjml' => self::MJML_RULES,
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'from_email' => strtolower(trim((string) $this->input('from_email'))) ?: null,
            'audience_id' => $this->input('audience_type') === 'all' ? null : $this->input('audience_id'),
        ]);
    }

    /** @return array<string, mixed> */
    public function attributesToSave(string $mjml): array
    {
        $data = $this->safe()->except('mjml');

        return [...$data, 'mjml' => $mjml, ...array_map(strval(...), array_intersect_key($data, array_flip(['subject', 'from_name', 'from_email'])))];
    }
}
