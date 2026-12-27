<?php

namespace App\Http\Controllers\Contacts;

use App\Contacts\EmailAddress;
use App\Contacts\Suppressions;
use App\Enums\AuditAction;
use App\Enums\SuppressionReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\StoreSuppressionsRequest;
use App\Models\Suppression;
use App\Models\Team;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SuppressionController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request, Team $currentTeam): Response
    {
        Gate::authorize('viewContacts', $currentTeam);

        $search = mb_substr(trim($request->string('q')->value()), 0, 254);
        // The hash also finds addresses whose contact was deleted.
        $exact = EmailAddress::normalize($search);

        $suppressions = Suppression::query()
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('email', '%'.addcslashes($search, '\\%_').'%')
                ->when($exact, fn ($query) => $query->orWhere('email_hash', EmailAddress::hash((string) $exact)))))
            ->latest('id')
            ->simplePaginate(50)
            ->withQueryString()
            ->through(fn (Suppression $suppression): array => [
                'id' => $suppression->id,
                'email' => $suppression->email,
                'reason' => $suppression->reason->label(),
                'removable' => ! $suppression->reason->decidedByContact(),
                'date' => $suppression->created_at->toISOString(),
            ]);

        return Inertia::render('contacts/Suppressions', [
            'suppressions' => $suppressions->items(),
            'search' => $search,
            'canManage' => $request->user()->can('manageContacts', $currentTeam),
            'previousPageUrl' => $suppressions->previousPageUrl(),
            'nextPageUrl' => $suppressions->nextPageUrl(),
        ]);
    }

    public function store(StoreSuppressionsRequest $request, Team $currentTeam, Suppressions $suppressions): RedirectResponse
    {
        $emails = $request->emails();

        foreach ($emails as $email) {
            $suppressions->add($email, SuppressionReason::Manual, $request->user()->id);
        }

        $this->audit->record(AuditAction::SuppressionAdded, $currentTeam, properties: ['summary' => (string) count($emails)]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':count addresses blocked.', ['count' => count($emails)])]);

        return to_route('contacts.suppressions.index', $currentTeam);
    }

    public function destroy(Team $currentTeam, Suppression $suppression): RedirectResponse
    {
        Gate::authorize('manageContacts', $currentTeam);
        abort_if($suppression->reason->decidedByContact(), 422, __('Only the person can subscribe again.'));

        // Repeats the condition in case the person unsubscribes at the same time.
        Suppression::whereKey($suppression->id)
            ->whereNotIn('reason', [SuppressionReason::Unsubscribed, SuppressionReason::Complaint])
            ->delete();

        $this->audit->record(AuditAction::SuppressionRemoved, $currentTeam, properties: ['summary' => $suppression->reason->value]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Address unblocked.')]);

        return to_route('contacts.suppressions.index', $currentTeam);
    }
}
