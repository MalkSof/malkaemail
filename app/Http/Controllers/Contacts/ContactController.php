<?php

namespace App\Http\Controllers\Contacts;

use App\Contacts\ContactFilter;
use App\Contacts\Suppressions;
use App\Enums\AuditAction;
use App\Enums\SuppressionReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\FilterContactsRequest;
use App\Http\Requests\Contacts\SaveContactRequest;
use App\Models\Consent;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\CustomField;
use App\Models\Segment;
use App\Models\Tag;
use App\Models\Team;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(FilterContactsRequest $request, Team $currentTeam, ContactFilter $filter): Response
    {
        $filters = array_filter($request->validated(), fn (mixed $value) => $value !== null);
        $query = $filter->query($filters);
        $total = $query->count();

        $contacts = $query
            ->with(['tags:id,name', 'suppression'])
            ->latest('id')
            ->simplePaginate(50)
            ->withQueryString()
            ->through(fn (Contact $contact): array => [
                'id' => $contact->id,
                'email' => $contact->email,
                'name' => trim("{$contact->first_name} {$contact->last_name}"),
                'tags' => $contact->tags->pluck('name'),
                'blocked' => $contact->suppression?->reason->label(),
                'date' => $contact->created_at->toISOString(),
            ]);

        return Inertia::render('contacts/Index', [
            'contacts' => $contacts->items(),
            'total' => $total,
            'filters' => (object) $filters,
            'lists' => ContactList::orderBy('name')->get(['id', 'name']),
            'tags' => Tag::orderBy('name')->get(['id', 'name']),
            'segments' => Segment::orderBy('name')->get(['id', 'name']),
            'can' => [
                'manage' => $request->user()->can('manageContacts', $currentTeam),
                'export' => $request->user()->can('exportContacts', $currentTeam),
            ],
            'previousPageUrl' => $contacts->previousPageUrl(),
            'nextPageUrl' => $contacts->nextPageUrl(),
        ]);
    }

    public function create(Team $currentTeam): Response
    {
        Gate::authorize('manageContacts', $currentTeam);

        return $this->form(null, true);
    }

    public function store(SaveContactRequest $request, Team $currentTeam): RedirectResponse
    {
        $contact = DB::transaction(function () use ($request): Contact {
            $contact = Contact::create(['email' => $request->email(), ...$request->attributesToSave()]);
            $contact->lists()->sync($request->validated('lists') ?? []);
            $contact->tags()->sync($request->validated('tags') ?? []);
            Consent::create([
                'contact_id' => $contact->id, 'user_id' => $request->user()->id,
                'type' => 'granted', 'source' => 'manual', 'evidence' => $request->validated('consent_evidence'),
            ]);

            return $contact;
        });

        $this->audit->record(AuditAction::ContactCreated, $currentTeam, properties: ['summary' => "#{$contact->id}"]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Contact created.')]);

        return to_route('contacts.show', [$currentTeam, $contact]);
    }

    public function show(Request $request, Team $currentTeam, Contact $contact): Response
    {
        Gate::authorize('viewContacts', $currentTeam);

        return $this->form($contact, $request->user()->can('manageContacts', $currentTeam));
    }

    public function update(SaveContactRequest $request, Team $currentTeam, Contact $contact): RedirectResponse
    {
        DB::transaction(function () use ($request, $contact): void {
            $contact->update($request->attributesToSave());
            $contact->lists()->sync($request->validated('lists') ?? []);
            $contact->tags()->sync($request->validated('tags') ?? []);
        });

        $this->audit->record(AuditAction::ContactUpdated, $currentTeam, properties: ['summary' => "#{$contact->id}"]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Contact updated.')]);

        return to_route('contacts.show', [$currentTeam, $contact]);
    }

    public function destroy(Team $currentTeam, Contact $contact, Suppressions $suppressions): RedirectResponse
    {
        Gate::authorize('manageContacts', $currentTeam);

        $suppressions->forget($contact);
        $this->audit->record(AuditAction::ContactDeleted, $currentTeam, properties: ['summary' => "#{$contact->id}"]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Contact deleted.')]);

        return to_route('contacts.index', $currentTeam);
    }

    /** For a person who asked to unsubscribe by another channel. */
    public function unsubscribe(Request $request, Team $currentTeam, Contact $contact, Suppressions $suppressions): RedirectResponse
    {
        Gate::authorize('manageContacts', $currentTeam);

        $suppressions->add($contact->email, SuppressionReason::Unsubscribed, $request->user()->id);
        $this->audit->record(AuditAction::SuppressionAdded, $currentTeam, properties: ['summary' => "#{$contact->id}"]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Contact unsubscribed.')]);

        return to_route('contacts.show', [$currentTeam, $contact]);
    }

    private function form(?Contact $contact, bool $canManage): Response
    {
        $contact?->load(['lists:id', 'tags:id', 'suppression', 'consents' => fn ($query) => $query->with('import')->latest('id')->limit(50)]);

        return Inertia::render('contacts/Form', [
            'contact' => $contact === null ? null : [
                'id' => $contact->id,
                'email' => $contact->email,
                'firstName' => $contact->first_name,
                'lastName' => $contact->last_name,
                'fields' => (object) $contact->fields,
                'lists' => $contact->lists->pluck('id'),
                'tags' => $contact->tags->pluck('id'),
                'blocked' => $contact->suppression?->reason->label(),
                'unsubscribed' => $contact->suppression?->reason->decidedByContact() ?? false,
                'consents' => $contact->consents->map(fn (Consent $consent): array => [
                    'id' => $consent->id,
                    'granted' => $consent->type === 'granted',
                    'evidence' => match (true) {
                        $consent->type === 'withdrawn' => SuppressionReason::tryFrom((string) $consent->evidence)?->label(),
                        $consent->import !== null => "{$consent->import->original_name}: {$consent->import->consent_evidence}",
                        default => $consent->evidence,
                    },
                    'date' => $consent->created_at->toISOString(),
                ]),
            ],
            'customFields' => CustomField::orderBy('name')->get(['key', 'name', 'type']),
            'lists' => ContactList::orderBy('name')->get(['id', 'name']),
            'tags' => Tag::orderBy('name')->get(['id', 'name']),
            'canManage' => $canManage,
        ]);
    }
}
