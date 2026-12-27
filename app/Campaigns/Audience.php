<?php

namespace App\Campaigns;

use App\Contacts\ContactFilter;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Segment;
use App\Models\Tag;
use Illuminate\Database\Eloquent\Builder;

/** Who receives a campaign. Suppressed addresses are never included. */
class Audience
{
    public const TYPES = ['all', 'list', 'tag', 'segment'];

    public function __construct(private ContactFilter $filter) {}

    /** @return Builder<Contact>|null Null when the list, tag or segment no longer exists */
    public function query(?string $type, ?int $id): ?Builder
    {
        if (! $this->exists($type, $id)) {
            return null;
        }

        return $this->filter->query([
            'list' => $type === 'list' ? $id : null,
            'tag' => $type === 'tag' ? $id : null,
            'segment' => $type === 'segment' ? $id : null,
            'status' => 'active',
        ]);
    }

    public function exists(?string $type, ?int $id): bool
    {
        return match ($type) {
            'all' => true,
            'list' => ContactList::whereKey($id)->exists(),
            'tag' => Tag::whereKey($id)->exists(),
            'segment' => Segment::whereKey($id)->exists(),
            default => false,
        };
    }

    public function label(Campaign $campaign): ?string
    {
        return match ($campaign->audience_type) {
            'all' => __('All contacts'),
            'list' => ContactList::whereKey($campaign->audience_id)->value('name'),
            'tag' => Tag::whereKey($campaign->audience_id)->value('name'),
            'segment' => Segment::whereKey($campaign->audience_id)->value('name'),
            default => null,
        };
    }
}
