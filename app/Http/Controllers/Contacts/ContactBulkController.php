<?php

namespace App\Http\Controllers\Contacts;

use App\Contacts\Suppressions;
use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\BulkContactsRequest;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Tag;
use App\Models\Team;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ContactBulkController extends Controller
{
    public function __invoke(BulkContactsRequest $request, Team $currentTeam, Suppressions $suppressions, AuditLogger $audit): RedirectResponse
    {
        $action = $request->validated('action');
        // The team scope drops ids of other companies.
        $contacts = Contact::whereKey($request->validated('contacts'))->get();
        $ids = $contacts->modelKeys();

        DB::transaction(function () use ($action, $request, $contacts, $ids, $suppressions): void {
            $target = (int) $request->validated('target');

            match ($action) {
                'add_list' => ContactList::findOrFail($target)->contacts()->syncWithoutDetaching($ids),
                'remove_list' => ContactList::findOrFail($target)->contacts()->detach($ids),
                'add_tag' => Tag::findOrFail($target)->contacts()->syncWithoutDetaching($ids),
                'remove_tag' => Tag::findOrFail($target)->contacts()->detach($ids),
                default => $contacts->each(fn (Contact $contact) => $suppressions->forget($contact)),
            };
        });

        $audit->record(
            $action === 'delete' ? AuditAction::ContactDeleted : AuditAction::ContactUpdated,
            $currentTeam,
            properties: ['summary' => implode(' ', array_map(fn (int $id) => "#{$id}", $ids)), 'action' => $action, 'target' => $request->validated('target')],
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':count contacts changed.', ['count' => $contacts->count()])]);

        return back();
    }
}
