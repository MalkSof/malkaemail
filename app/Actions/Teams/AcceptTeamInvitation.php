<?php

namespace App\Actions\Teams;

use App\Enums\AuditAction;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class AcceptTeamInvitation
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * Add the user to the invitation's team and mark the invitation as accepted.
     */
    public function handle(User $user, TeamInvitation $invitation): void
    {
        DB::transaction(function () use ($user, $invitation) {
            $team = $invitation->team;

            $team->memberships()->firstOrCreate(
                ['user_id' => $user->id],
                ['role' => $invitation->role],
            );

            $invitation->update(['accepted_at' => now()]);

            $user->switchTeam($team);

            $this->audit->record(AuditAction::MemberJoined, $team, $user, ['summary' => $invitation->role->value]);
        });
    }
}
