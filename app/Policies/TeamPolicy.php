<?php

namespace App\Policies;

use App\Enums\TeamPermission;
use App\Models\Team;
use App\Models\User;

class TeamPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Team $team): bool
    {
        return $user->belongsToTeam($team);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::UpdateTeam);
    }

    /**
     * Determine whether the user can leave the team.
     */
    public function leave(User $user, Team $team): bool
    {
        return ! $team->is_personal
            && $user->belongsToTeam($team)
            && ! $user->ownsTeam($team);
    }

    /**
     * Determine whether the user can add a member to the team.
     */
    public function addMember(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::AddMember);
    }

    /**
     * Determine whether the user can update a member's role in the team.
     */
    public function updateMember(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::UpdateMember);
    }

    /**
     * Determine whether the user can remove a member from the team.
     */
    public function removeMember(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::RemoveMember);
    }

    /**
     * Determine whether the user can invite members to the team.
     */
    public function inviteMember(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::CreateInvitation);
    }

    /**
     * Determine whether the user can cancel invitations.
     */
    public function cancelInvitation(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::CancelInvitation);
    }

    /**
     * Determine whether the user can view the team's activity log.
     */
    public function viewActivity(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::ViewActivity);
    }

    /**
     * Determine whether the user can manage the provider and the sending domains.
     */
    public function manageSending(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::ManageSending);
    }

    /**
     * Determine whether the user can see contacts, segments and suppressions.
     */
    public function viewContacts(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::ViewContacts);
    }

    /**
     * Determine whether the user can change contacts, segments and suppressions.
     */
    public function manageContacts(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::ManageContacts);
    }

    /**
     * Determine whether the user can download the contacts.
     */
    public function exportContacts(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::ExportContacts);
    }

    /**
     * Determine whether the user can see templates.
     */
    public function viewContent(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::ViewContent);
    }

    /**
     * Determine whether the user can change templates and images.
     */
    public function manageContent(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::ManageContent);
    }

    /**
     * Determine whether the user can see campaigns and their reports.
     */
    public function viewCampaigns(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::ViewCampaigns);
    }

    /**
     * Determine whether the user can create, edit and delete drafts.
     */
    public function manageCampaigns(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::ManageCampaigns);
    }

    /**
     * Determine whether the user can start, schedule, pause and cancel campaigns.
     */
    public function sendCampaigns(User $user, Team $team): bool
    {
        return $user->hasTeamPermission($team, TeamPermission::SendCampaigns);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Team $team): bool
    {
        return ! $team->is_personal && $user->hasTeamPermission($team, TeamPermission::DeleteTeam);
    }
}
