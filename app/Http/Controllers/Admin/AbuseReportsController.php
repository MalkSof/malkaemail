<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AbuseReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AbuseReportsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Reports', [
            'reports' => AbuseReport::with('team')
                ->orderByRaw('resolved_at IS NOT NULL')->latest('id')
                ->simplePaginate(50)->through(self::data(...)),
        ]);
    }

    /** Marks it as resolved, or opens it again. */
    public function update(Request $request, AbuseReport $report): RedirectResponse
    {
        $resolved = $report->resolved_at === null;
        $report->forceFill([
            'resolved_at' => $resolved ? now() : null,
            'resolved_by' => $resolved ? $request->user()?->id : null,
        ])->save();

        return back();
    }

    /** @return array<string, mixed> */
    public static function data(AbuseReport $report): array
    {
        return [
            'id' => $report->id,
            'company' => $report->team?->only('name', 'slug', 'deleted_at'),
            'campaignId' => $report->campaign_id,
            'email' => $report->email,
            'message' => $report->message,
            'resolved' => $report->resolved_at !== null,
            'date' => $report->created_at->toISOString(),
        ];
    }
}
