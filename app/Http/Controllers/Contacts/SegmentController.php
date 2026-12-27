<?php

namespace App\Http\Controllers\Contacts;

use App\Contacts\SegmentRules;
use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\SaveSegmentRequest;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Segment;
use App\Models\Tag;
use App\Models\Team;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SegmentController extends Controller
{
    public function __construct(private AuditLogger $audit, private SegmentRules $rules) {}

    public function index(Request $request, Team $currentTeam): Response
    {
        Gate::authorize('viewContacts', $currentTeam);

        return Inertia::render('contacts/segments/Index', [
            'segments' => Segment::orderBy('name')->get()->map(fn (Segment $segment): array => [
                'id' => $segment->id,
                'name' => $segment->name,
                'conditions' => count($segment->rules['conditions']),
            ]),
            'canManage' => $request->user()->can('manageContacts', $currentTeam),
        ]);
    }

    public function create(Team $currentTeam): Response
    {
        Gate::authorize('manageContacts', $currentTeam);

        return $this->form(null);
    }

    public function edit(Team $currentTeam, Segment $segment): Response
    {
        Gate::authorize('manageContacts', $currentTeam);

        return $this->form($segment);
    }

    public function store(SaveSegmentRequest $request, Team $currentTeam): RedirectResponse
    {
        $segment = Segment::create(['name' => $request->validated('name'), 'rules' => $request->segmentRules()]);

        return $this->done($currentTeam, AuditAction::GroupCreated, $segment->name);
    }

    public function update(SaveSegmentRequest $request, Team $currentTeam, Segment $segment): RedirectResponse
    {
        $segment->update(['name' => $request->validated('name'), 'rules' => $request->segmentRules()]);

        return $this->done($currentTeam, AuditAction::GroupUpdated, $segment->name);
    }

    public function destroy(Team $currentTeam, Segment $segment): RedirectResponse
    {
        Gate::authorize('manageContacts', $currentTeam);

        $segment->delete();

        return $this->done($currentTeam, AuditAction::GroupDeleted, $segment->name);
    }

    /** How many contacts match, before saving. */
    public function preview(SaveSegmentRequest $request, Team $currentTeam): JsonResponse
    {
        $query = Contact::query();
        $this->rules->apply($query, $request->segmentRules());

        return response()->json(['total' => $query->count(), 'mailable' => $query->mailable()->count()]);
    }

    private function form(?Segment $segment): Response
    {
        return Inertia::render('contacts/segments/Form', [
            'segment' => $segment?->only('id', 'name', 'rules'),
            'fields' => collect($this->rules->fields())->map(fn (array $field, string $key) => ['key' => $key, ...$field])->values(),
            'operators' => SegmentRules::operators(),
            'withoutValue' => SegmentRules::operatorsWithoutValue(),
            'lists' => ContactList::orderBy('name')->get(['id', 'name']),
            'tags' => Tag::orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function done(Team $team, AuditAction $action, string $summary): RedirectResponse
    {
        $this->audit->record($action, $team, properties: ['summary' => $summary]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Changes saved.')]);

        return to_route('contacts.segments.index', $team);
    }
}
