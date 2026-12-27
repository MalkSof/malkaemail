<?php

namespace App\Contacts;

use App\Enums\SuppressionReason;
use App\Models\Consent;
use App\Models\Contact;
use App\Models\Suppression;
use App\Tenancy\TeamContext;
use Illuminate\Support\Facades\DB;

/** Every suppression goes through here. */
class Suppressions
{
    public function __construct(private TeamContext $context) {}

    /**
     * Safe to repeat. What the person decided replaces other reasons, never the opposite.
     *
     * @param  string  $email  Already normalized
     */
    public function add(string $email, SuppressionReason $reason, ?int $userId = null): void
    {
        $this->save(EmailAddress::hash($email), $email, $reason, $userId);
    }

    /** For someone who received an email. The contact may have been deleted since. */
    public function addHash(string $hash, SuppressionReason $reason): void
    {
        $this->save($hash, Contact::where('email_hash', $hash)->value('email'), $reason, null);
    }

    private function save(string $hash, ?string $email, SuppressionReason $reason, ?int $userId): void
    {
        DB::transaction(function () use ($hash, $email, $reason, $userId): void {
            $replaces = $reason->decidedByContact() ? 'TRUE' : 'FALSE';
            $changed = DB::affectingStatement(
                "INSERT INTO suppressions (team_id, email_hash, email, reason, user_id, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?)
                ON CONFLICT (team_id, email_hash) DO UPDATE
                    SET reason = excluded.reason, user_id = excluded.user_id, updated_at = excluded.updated_at
                    WHERE {$replaces} AND suppressions.reason NOT IN (?, ?)",
                [
                    $this->context->id(), $hash, $email, $reason->value, $userId, now(), now(),
                    SuppressionReason::Unsubscribed->value, SuppressionReason::Complaint->value,
                ],
            );

            $contactId = $changed > 0 && $reason->decidedByContact() ? Contact::where('email_hash', $hash)->value('id') : null;

            if ($contactId !== null) {
                Consent::create([
                    'contact_id' => $contactId, 'user_id' => $userId, 'type' => 'withdrawn', 'source' => 'manual', 'evidence' => $reason->value,
                ]);
            }
        });
    }

    public function has(string $email): bool
    {
        return Suppression::where('email_hash', EmailAddress::hash($email))->exists();
    }

    /** Deletes the contact. If it was suppressed, only the hash remains. */
    public function forget(Contact $contact): void
    {
        DB::transaction(function () use ($contact): void {
            Suppression::where('email_hash', $contact->email_hash)->update(['email' => null]);
            $contact->delete();
        });
    }
}
