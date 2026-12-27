<?php

namespace App\Models;

use App\Contacts\EmailAddress;
use App\Tenancy\BelongsToTeam;
use App\Tenancy\TeamContext;
use Carbon\CarbonImmutable;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Data classification: Confidential (personal data).
 *
 * The email never changes: consents and suppressions refer to that address.
 *
 * @property int $id
 * @property int $team_id
 * @property string $email
 * @property string $email_hash
 * @property string|null $first_name
 * @property string|null $last_name
 * @property array<string, string|int|float|bool> $fields
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, ContactList> $lists
 * @property-read Collection<int, Tag> $tags
 * @property-read Collection<int, Consent> $consents
 * @property-read Suppression|null $suppression
 */
#[Fillable(['email', 'first_name', 'last_name', 'fields'])]
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use BelongsToTeam, HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['fields' => '{}'];

    protected static function booted(): void
    {
        static::creating(function (Contact $contact): void {
            $contact->email_hash = EmailAddress::hash($contact->email);
        });

        static::updating(function (Contact $contact): void {
            throw_if($contact->isDirty('email'), new LogicException('The email of a contact cannot change.'));
        });
    }

    /** @return BelongsToMany<ContactList, $this> */
    public function lists(): BelongsToMany
    {
        return $this->belongsToMany(ContactList::class, 'contact_list_members')
            ->withPivotValue('team_id', app(TeamContext::class)->id());
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)
            ->withPivotValue('team_id', app(TeamContext::class)->id());
    }

    /** @return HasMany<Consent, $this> */
    public function consents(): HasMany
    {
        return $this->hasMany(Consent::class);
    }

    /** @return HasOne<Suppression, $this> */
    public function suppression(): HasOne
    {
        return $this->hasOne(Suppression::class, 'email_hash', 'email_hash');
    }

    /** @param Builder<Contact> $query */
    #[Scope]
    protected function mailable(Builder $query): void
    {
        $query->whereDoesntHave('suppression');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['fields' => 'array'];
    }
}
