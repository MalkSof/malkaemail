<?php

namespace App\Admin;

use App\Campaigns\CampaignControl;
use App\Enums\AuditAction;
use App\Enums\CampaignProblem;
use App\Enums\CampaignStatus;
use App\Enums\SendingStatus;
use App\Enums\TeamRole;
use App\Jobs\SyncSesTenant;
use App\Models\Campaign;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Admin\AdminAlert;
use App\Notifications\Admin\SendingStatusChanged;
use App\Services\AuditLogger;
use App\Tenancy\TeamContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Decides whether a company may send. */
class CompanyControl
{
    public function __construct(private TeamContext $context, private CampaignControl $campaigns, private AuditLogger $audit) {}

    public function approve(Team $team): void
    {
        $this->change($team, SendingStatus::Active);
    }

    /** @param CampaignProblem|string $reason Shown to the company */
    public function suspend(Team $team, CampaignProblem|string $reason): void
    {
        $this->change($team, SendingStatus::Suspended, $reason);
    }

    private function change(Team $team, SendingStatus $status, CampaignProblem|string|null $reason = null): void
    {
        $changed = DB::transaction(function () use ($team, $status, $reason): bool {
            $current = Team::whereKey($team->id)->lockForUpdate()->firstOrFail();

            if ($current->sending_status === $status) {
                return false;
            }

            $current->forceFill([
                'sending_status' => $status,
                // A code is translated for each reader. A text was written by a person.
                'sending_status_reason' => $reason instanceof CampaignProblem ? $reason->value : $reason,
                ...($status === SendingStatus::Active ? ['reputation_since' => now()] : []),
            ])->save();

            if ($status === SendingStatus::Suspended) {
                $problem = $reason instanceof CampaignProblem ? $reason : CampaignProblem::NotAllowed;
                $this->context->run($team, fn () => Campaign::where('status', CampaignStatus::Sending)->get()
                    ->each(fn (Campaign $campaign) => $this->campaigns->pause($campaign, $problem)));
            }

            $this->audit->record(
                $status === SendingStatus::Active ? AuditAction::SendingApproved : AuditAction::SendingSuspended,
                $team,
                properties: ['summary' => $current->sendingStatusReason()],
            );

            return true;
        });

        $team->refresh();

        if (! $changed) {
            return;
        }

        SyncSesTenant::dispatch($team->id);
        Notification::send(
            $team->members()->wherePivot('role', TeamRole::Owner->value)->get(),
            new SendingStatusChanged($team),
        );

        if ($reason instanceof CampaignProblem) {
            self::alertAdmins(new AdminAlert('suspended', $team));
        }
    }

    public static function alertAdmins(AdminAlert $alert): void
    {
        Notification::send(User::where('is_admin', true)->get(), $alert);
    }
}
