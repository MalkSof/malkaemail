<?php

namespace App\Http\Controllers;

use App\Admin\CompanyControl;
use App\Http\Requests\StoreAbuseReportRequest;
use App\Models\AbuseReport;
use App\Notifications\Admin\AdminAlert;
use App\Tracking\TrackingLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AbuseReportController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('Abuse', ['reference' => mb_substr($request->string('ref')->toString(), 0, 62)]);
    }

    public function store(StoreAbuseReportRequest $request, TrackingLinks $links): RedirectResponse
    {
        // The unsubscribe link of the email says who sent it. Without it, the text must be enough.
        [$recipientId] = $links->read('u', (string) $request->validated('reference')) ?? [null];
        $source = $recipientId === null ? null : DB::table('campaign_recipients')->where('id', $recipientId)->first(['team_id', 'campaign_id']);

        $report = AbuseReport::create([
            ...$request->safe()->only(['message', 'email']),
            'team_id' => $source?->team_id,
            'campaign_id' => $source?->campaign_id,
        ]);

        CompanyControl::alertAdmins(new AdminAlert('abuse', $report->team));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Thank you. We are going to review it.')]);

        return back();
    }
}
