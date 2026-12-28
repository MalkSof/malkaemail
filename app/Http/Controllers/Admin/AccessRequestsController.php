<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccessRequest;
use App\Notifications\Admin\AccessInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AccessRequestsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Requests', [
            'requests' => AccessRequest::query()
                ->orderByRaw('invited_at IS NOT NULL')->latest('id')
                ->simplePaginate(50)->through(fn (AccessRequest $access) => [
                    ...$access->only('id', 'company', 'email', 'message'),
                    'invitedAt' => $access->invited_at?->toISOString(),
                    'date' => $access->created_at->toISOString(),
                ]),
        ]);
    }

    /** Sends the invitation, or sends it again with a new link. */
    public function update(AccessRequest $accessRequest): RedirectResponse
    {
        $accessRequest->forceFill(['code' => Str::random(64), 'invited_at' => now()])->save();

        Notification::route('mail', $accessRequest->email)
            ->notify((new AccessInvitation($accessRequest->code))->locale($accessRequest->locale));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation sent.')]);

        return back();
    }

    public function destroy(AccessRequest $accessRequest): RedirectResponse
    {
        $accessRequest->delete();

        return back();
    }
}
