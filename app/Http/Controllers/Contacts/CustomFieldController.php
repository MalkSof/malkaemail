<?php

namespace App\Http\Controllers\Contacts;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\SaveCustomFieldRequest;
use App\Models\CustomField;
use App\Models\Segment;
use App\Models\Team;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class CustomFieldController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function store(SaveCustomFieldRequest $request, Team $currentTeam): RedirectResponse
    {
        $field = CustomField::create([...$request->validated(), 'key' => CustomField::keyFor($request->validated('name'))]);

        return $this->done($currentTeam, AuditAction::GroupCreated, $field->name);
    }

    public function update(SaveCustomFieldRequest $request, Team $currentTeam, CustomField $field): RedirectResponse
    {
        $previous = $field->name;
        $field->update($request->validated());

        return $this->done($currentTeam, AuditAction::GroupUpdated, "{$previous} → {$field->name}");
    }

    public function destroy(Team $currentTeam, CustomField $field): RedirectResponse
    {
        Gate::authorize('manageContacts', $currentTeam);

        if (Segment::anyUses("field:{$field->key}")) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('A segment uses it. Change the segment first.')]);

            return to_route('contacts.groups.index', $currentTeam);
        }

        DB::transaction(function () use ($field): void {
            $field->delete();
            // jsonb_exists is the function behind the "?" operator, which PDO reads as a parameter.
            DB::update(
                'UPDATE contacts SET fields = fields - ?::text WHERE team_id = ? AND jsonb_exists(fields, ?)',
                [$field->key, $field->team_id, $field->key],
            );
        });

        return $this->done($currentTeam, AuditAction::GroupDeleted, $field->name);
    }

    private function done(Team $team, AuditAction $action, string $summary): RedirectResponse
    {
        $this->audit->record($action, $team, properties: ['summary' => $summary]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Changes saved.')]);

        return to_route('contacts.groups.index', $team);
    }
}
