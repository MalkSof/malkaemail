<?php

namespace App\Contacts;

use App\Models\Contact;
use App\Models\Segment;
use Illuminate\Database\Eloquent\Builder;

/** The filters of the contacts page, shared by the list and the export. */
class ContactFilter
{
    public function __construct(private SegmentRules $rules) {}

    /**
     * @param  array{q?: string|null, list?: int|string|null, tag?: int|string|null, segment?: int|string|null, status?: string|null}  $filters
     * @return Builder<Contact>
     */
    public function query(array $filters): Builder
    {
        $query = Contact::query();

        if (($filters['q'] ?? null) !== null) {
            $like = '%'.addcslashes($filters['q'], '\\%_').'%';
            $query->whereRaw("(contacts.email ILIKE ? OR concat_ws(' ', contacts.first_name, contacts.last_name) ILIKE ?)", [$like, $like]);
        }

        if (($filters['list'] ?? null) !== null) {
            $query->whereHas('lists', fn (Builder $list) => $list->where('contact_lists.id', $filters['list']));
        }

        if (($filters['tag'] ?? null) !== null) {
            $query->whereHas('tags', fn (Builder $tag) => $tag->where('tags.id', $filters['tag']));
        }

        if (($filters['segment'] ?? null) !== null) {
            $this->rules->apply($query, Segment::findOrFail($filters['segment'])->rules);
        }

        match ($filters['status'] ?? null) {
            'active' => $query->mailable(),
            'suppressed' => $query->whereHas('suppression'),
            default => null,
        };

        return $query;
    }
}
