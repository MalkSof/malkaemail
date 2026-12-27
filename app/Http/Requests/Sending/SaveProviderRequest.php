<?php

namespace App\Http\Requests\Sending;

use App\Enums\ProviderType;
use App\Mail\Providers\ProviderFactory;
use App\Models\ProviderConnection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveProviderRequest extends FormRequest
{
    public function authorize(ProviderFactory $providers): bool
    {
        return $providers->teamsBringTheirOwn()
            && $this->user()->can('manageSending', $this->route('team'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $ses = 'exclude_unless:type,ses';
        $smtp = 'exclude_unless:type,smtp';

        return [
            'type' => ['required', Rule::enum(ProviderType::class)->only([ProviderType::Ses, ProviderType::Smtp])],

            // The region becomes part of a host name, so its format is strict.
            'region' => [$ses, 'required', 'string', 'max:30', 'regex:/\A[a-z]{2}(-[a-z]+){1,2}-\d\z/'],
            'key' => [$ses, 'required', 'string', 'regex:/\A[A-Z0-9]{16,128}\z/'],
            'secret' => [$ses, 'required', 'string', 'max:200'],

            'host' => [$smtp, 'required', 'string', 'max:253', 'regex:/\A[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?\z/'],
            'port' => [$smtp, 'required', 'integer', Rule::in([25, 465, 587, 2525])],
            'username' => [$smtp, 'nullable', 'string', 'max:255'],
            'password' => [$smtp, Rule::requiredIf(fn () => $this->filled('username') && ! $this->keepsPassword()), 'nullable', 'string', 'max:255'],
        ];
    }

    public function providerType(): ProviderType
    {
        return ProviderType::from($this->validated('type'));
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        $settings = $this->safe()->except('type');

        if ($this->providerType() === ProviderType::Smtp && blank($settings['password'] ?? null) && $this->keepsPassword()) {
            $settings['password'] = ProviderConnection::first()?->settings['password'];
        }

        return $settings;
    }

    /**
     * The saved password is reused only for the same server and user.
     * Otherwise, changing the host would reveal it to another server.
     */
    private function keepsPassword(): bool
    {
        $current = ProviderConnection::first();

        return $current?->type === ProviderType::Smtp
            && $current->settings['host'] === $this->input('host')
            && (int) $current->settings['port'] === (int) $this->input('port')
            && ($current->settings['username'] ?? null) === $this->input('username');
    }
}
