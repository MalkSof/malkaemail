<?php

namespace App\Http\Controllers\Sending;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sending\SaveProviderRequest;
use App\Mail\Domains\DomainService;
use App\Mail\Events\SesEventSetup;
use App\Mail\Providers\ProviderException;
use App\Mail\Providers\ProviderFactory;
use App\Models\ProviderConnection;
use App\Models\Team;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProviderConnectionController extends Controller
{
    public function __construct(private AuditLogger $audit, private DomainService $domains) {}

    public function update(SaveProviderRequest $request, Team $team, ProviderFactory $providers): RedirectResponse
    {
        $type = $request->providerType();
        $settings = $request->settings();

        try {
            $providers->make($type, $settings)->checkConnection();
        } catch (ProviderException $e) {
            throw ValidationException::withMessages(['type' => $e->getMessage()]);
        }

        DB::transaction(function () use ($team, $type, $settings) {
            ProviderConnection::updateOrCreate([], ['type' => $type, 'settings' => $settings]);
            $this->domains->resetAfterProviderChange();
            $this->audit->record(AuditAction::ProviderConnected, $team, properties: ['summary' => $type->label()]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Provider connected.')]);

        return to_route('teams.sending', $team);
    }

    /** Asks Amazon to tell us about deliveries, bounces and complaints. */
    public function activateEvents(Team $team, SesEventSetup $setup): RedirectResponse
    {
        Gate::authorize('manageSending', $team);

        try {
            $setup->run(ProviderConnection::firstOrFail());
        } catch (ProviderException $e) {
            throw ValidationException::withMessages(['events' => $e->getMessage()]);
        }

        $this->audit->record(AuditAction::EventsActivated, $team);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Activated. Amazon will confirm it in a moment.')]);

        return to_route('teams.sending', $team);
    }

    public function destroy(Team $team): RedirectResponse
    {
        Gate::authorize('manageSending', $team);

        DB::transaction(function () use ($team) {
            ProviderConnection::firstOrFail()->delete();
            $this->domains->resetAfterProviderChange();
            $this->audit->record(AuditAction::ProviderDisconnected, $team);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Provider disconnected.')]);

        return to_route('teams.sending', $team);
    }
}
