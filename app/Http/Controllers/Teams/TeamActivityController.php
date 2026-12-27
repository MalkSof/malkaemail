<?php

namespace App\Http\Controllers\Teams;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Team;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TeamActivityController extends Controller
{
    public function __invoke(Team $team): Response
    {
        Gate::authorize('viewActivity', $team);

        $logs = AuditLog::query()
            ->with('user:id,name')
            ->latest('id')
            ->simplePaginate(50)
            ->through(fn (AuditLog $log): array => [
                'id' => $log->id,
                'action' => $log->action->label(),
                'user' => $log->user?->name,
                'details' => $log->properties['summary'] ?? null,
                'date' => $log->created_at->toISOString(),
            ]);

        return Inertia::render('teams/Activity', [
            'team' => $team->only('name', 'slug'),
            'logs' => $logs->items(),
            'previousPageUrl' => $logs->previousPageUrl(),
            'nextPageUrl' => $logs->nextPageUrl(),
        ]);
    }
}
