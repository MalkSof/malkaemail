<?php

namespace App\Models;

use App\Enums\ProviderType;
use App\Tenancy\BelongsToTeam;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The provider a company connected. One per company.
 *
 * Data classification: Sensitive (settings hold credentials, encrypted).
 *
 * @property int $id
 * @property int $team_id
 * @property ProviderType $type
 * @property array<string, mixed> $settings
 * @property string $webhook_token
 * @property string|null $topic_arn
 * @property string|null $configuration_set
 * @property CarbonImmutable|null $events_confirmed_at
 */
#[Fillable(['type', 'settings'])]
#[Hidden(['settings', 'webhook_token'])]
class ProviderConnection extends Model
{
    use BelongsToTeam;

    protected static function booted(): void
    {
        static::creating(fn (ProviderConnection $connection) => $connection->webhook_token = Str::random(40));
        // Another account or region: its events must be activated again.
        static::updating(function (ProviderConnection $connection): void {
            if ($connection->isDirty(['type', 'settings'])) {
                $connection->forceFill(['topic_arn' => null, 'configuration_set' => null, 'events_confirmed_at' => null]);
            }
        });
    }

    /**
     * What the owner may see again. Secrets are never sent back.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'type' => $this->type->value,
            'label' => $this->type->label(),
            'region' => $this->settings['region'] ?? null,
            'host' => $this->settings['host'] ?? null,
            'port' => $this->settings['port'] ?? null,
            'username' => $this->settings['username'] ?? null,
            'eventsActive' => $this->configuration_set !== null,
            'eventsConfirmed' => $this->events_confirmed_at !== null,
            'key' => isset($this->settings['key']) ? '••••'.substr($this->settings['key'], -4) : null,
        ];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => ProviderType::class, 'settings' => 'encrypted:array', 'events_confirmed_at' => 'datetime'];
    }
}
