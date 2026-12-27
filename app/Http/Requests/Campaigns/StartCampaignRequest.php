<?php

namespace App\Http\Requests\Campaigns;

use Illuminate\Foundation\Http\FormRequest;

class StartCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('sendCampaigns', $this->route('current_team'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // With time zone: the browser knows it, the server does not.
        return ['scheduled_at' => ['nullable', 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:s.vp', 'after:now', 'before:+1 year']];
    }
}
