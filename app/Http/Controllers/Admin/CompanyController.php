<?php

namespace App\Http\Controllers\Admin;

use App\Admin\CompanyControl;
use App\Campaigns\DailyLimit;
use App\Campaigns\Reputation;
use App\Enums\AuditAction;
use App\Enums\SendingStatus;
use App\Enums\TeamRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateCompanyRequest;
use App\Models\AbuseReport;
use App\Models\AccessRequest;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\SendingDomain;
use App\Models\Team;
use App\Models\User;
use App\Services\AuditLogger;
use App\Tenancy\TeamContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The administrator sees numbers and domains, never the contacts of a company. */
class CompanyController extends Controller
{
    public function __construct(private Reputation $reputation) {}

    public function index(Request $request): Response
    {
        $search = trim($request->string('search')->toString());
        $status = SendingStatus::tryFrom($request->string('status')->toString());

        $companies = Team::query()
            ->with(['members' => fn ($query) => $query->wherePivot('role', TeamRole::Owner->value)])
            ->when($status, fn ($query) => $query->where('sending_status', $status))
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('name', '%'.addcslashes($search, '%_\\').'%')
                ->orWhereHas('members', fn ($query) => $query->where('email', strtolower($search)))
                ->orWhereIn('id', DB::table('sending_domains')->where('name', strtolower($search))->select('team_id'))))
            ->orderByRaw("CASE sending_status WHEN 'pending' THEN 0 ELSE 1 END")
            ->latest('id')
            ->simplePaginate(50)->withQueryString();

        $numbers = $this->reputation->of($companies->getCollection());

        return Inertia::render('admin/Companies', [
            'companies' => $companies->through(fn (Team $team) => $this->summary($team, $numbers[$team->id])),
            'filters' => ['search' => $search, 'status' => $status?->value],
            'openReports' => AbuseReport::whereNull('resolved_at')->count(),
            'openRequests' => AccessRequest::whereNull('invited_at')->count(),
        ]);
    }

    public function show(Team $company, TeamContext $context): Response
    {
        $company->load(['members' => fn ($query) => $query->wherePivot('role', TeamRole::Owner->value)]);

        return Inertia::render('admin/Company', [
            'company' => [
                ...$this->summary($company, $this->reputation->of(collect([$company]))[$company->id]),
                'reason' => $company->sendingStatusReason(),
                'postalAddress' => $company->postal_address,
                'dailyLimit' => $company->daily_limit,
                'usedToday' => DailyLimit::usedToday($company->id),
                'createdAt' => $company->created_at?->toISOString(),
                ...$context->run($company, fn (): array => [
                    'contacts' => Contact::count(),
                    'domains' => SendingDomain::orderBy('name')->get()
                        ->map(fn (SendingDomain $domain) => ['name' => $domain->name, 'verified' => $domain->verified_at !== null])->all(),
                    // Enough to judge what it sends, without the people.
                    'campaigns' => Campaign::whereNotNull('started_at')->latest('started_at')->limit(10)->get()
                        ->map(fn (Campaign $campaign) => [
                            'id' => $campaign->id,
                            'subject' => $campaign->subject,
                            'from' => $campaign->from_email,
                            'recipients' => $campaign->recipients_count,
                            'statusLabel' => $campaign->status->label(),
                            'date' => $campaign->started_at?->toISOString(),
                        ])->all(),
                ]),
            ],
            'reports' => AbuseReport::where('team_id', $company->id)->latest('id')->limit(20)->get()->map(AbuseReportsController::data(...)),
            'defaultLimit' => config('malka.daily_limit'),
        ]);
    }

    public function update(UpdateCompanyRequest $request, Team $company, CompanyControl $control, AuditLogger $audit): RedirectResponse
    {
        $limit = $request->validated('daily_limit');

        if ($company->daily_limit !== ($limit === null ? null : (int) $limit)) {
            $company->forceFill(['daily_limit' => $limit])->save();
            $audit->record(AuditAction::DailyLimitChanged, $company, properties: ['summary' => $limit === null ? null : (string) $limit]);
        }

        $request->validated('status') === 'active'
            ? $control->approve($company)
            : $control->suspend($company, $request->string('reason')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Company updated.')]);

        return back();
    }

    /**
     * @param  array{sent: int, bounced: int, complained: int}  $numbers
     * @return array<string, mixed>
     */
    private function summary(Team $team, array $numbers): array
    {
        return [
            'name' => $team->name,
            'slug' => $team->slug,
            'status' => $team->sending_status->value,
            'statusLabel' => $team->sending_status->label(),
            'owners' => $team->members->map(fn (User $user) => $user->email)->all(),
            'atRisk' => $this->reputation->isAtRisk($numbers),
            ...$numbers,
        ];
    }
}
