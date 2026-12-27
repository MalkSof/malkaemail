<?php

namespace App\Http\Controllers\Contacts;

use App\Enums\AuditAction;
use App\Enums\CustomFieldType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\SaveGroupRequest;
use App\Models\ContactList;
use App\Models\CustomField;
use App\Models\Segment;
use App\Models\Tag;
use App\Models\Team;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Lists and tags, which behave the same. The page also shows the custom fields. */
class GroupController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request, Team $currentTeam): Response
    {
        Gate::authorize('viewContacts', $currentTeam);

        $summary = fn (ContactList|Tag $group): array => ['id' => $group->id, 'name' => $group->name, 'count' => $group->contacts_count];

        return Inertia::render('contacts/Groups', [
            'lists' => ContactList::withCount('contacts')->orderBy('name')->get()->map($summary),
            'tags' => Tag::withCount('contacts')->orderBy('name')->get()->map($summary),
            'customFields' => CustomField::orderBy('name')->get()->map(fn (CustomField $field): array => [
                'id' => $field->id, 'name' => $field->name, 'key' => $field->key, 'typeLabel' => $field->type->label(),
            ]),
            'fieldTypes' => array_map(fn (CustomFieldType $type) => ['value' => $type->value, 'label' => $type->label()], CustomFieldType::cases()),
            'canManage' => $request->user()->can('manageContacts', $currentTeam),
        ]);
    }

    public function store(SaveGroupRequest $request, Team $currentTeam, string $kind): RedirectResponse
    {
        $group = $kind === 'tags' ? Tag::create($request->validated()) : ContactList::create($request->validated());

        return $this->done($currentTeam, AuditAction::GroupCreated, $group->name);
    }

    public function update(SaveGroupRequest $request, Team $currentTeam, string $kind, int $group): RedirectResponse
    {
        $model = $this->find($kind, $group);
        $previous = $model->name;
        $model->update($request->validated());

        return $this->done($currentTeam, AuditAction::GroupUpdated, "{$previous} → {$model->name}");
    }

    /** Contacts are kept: only the grouping disappears. */
    public function destroy(Team $currentTeam, string $kind, int $group): RedirectResponse
    {
        Gate::authorize('manageContacts', $currentTeam);

        $model = $this->find($kind, $group);

        if (Segment::anyUses($kind === 'tags' ? 'tag' : 'list', $model->id)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('A segment uses it. Change the segment first.')]);

            return to_route('contacts.groups.index', $currentTeam);
        }

        $model->delete();

        return $this->done($currentTeam, AuditAction::GroupDeleted, $model->name);
    }

    private function find(string $kind, int $id): ContactList|Tag
    {
        return $kind === 'tags' ? Tag::findOrFail($id) : ContactList::findOrFail($id);
    }

    private function done(Team $team, AuditAction $action, string $summary): RedirectResponse
    {
        $this->audit->record($action, $team, properties: ['summary' => $summary]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Changes saved.')]);

        return to_route('contacts.groups.index', $team);
    }
}
