<?php

namespace App\Actions\Teams;

use App\Admin\CompanyControl;
use App\Enums\AuditAction;
use App\Enums\SendingStatus;
use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Admin\AdminAlert;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class CreateTeam
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * Create a new team and add the user as owner.
     */
    public function handle(User $user, string $name, bool $isPersonal = false): Team
    {
        return DB::transaction(function () use ($user, $name, $isPersonal) {
            $team = Team::create([
                'name' => $name,
                'is_personal' => $isPersonal,
            ]);

            $team->memberships()->create([
                'user_id' => $user->id,
                'role' => TeamRole::Owner,
            ]);

            $user->switchTeam($team);

            $this->audit->record(AuditAction::TeamCreated, $team, $user, ['summary' => $name]);

            if ($team->sending_status === SendingStatus::Pending) {
                CompanyControl::alertAdmins(new AdminAlert('pending', $team));
            }

            return $team;
        });
    }
}
