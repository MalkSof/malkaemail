<?php

namespace App\Enums;

enum TeamPermission: string
{
    case UpdateTeam = 'team:update';
    case DeleteTeam = 'team:delete';
    case ViewActivity = 'team:view-activity';
    case ManageSending = 'sending:manage';

    case ViewContacts = 'contacts:view';
    case ManageContacts = 'contacts:manage';
    case ExportContacts = 'contacts:export';

    case ViewContent = 'content:view';
    case ManageContent = 'content:manage';

    case ViewCampaigns = 'campaigns:view';
    case ManageCampaigns = 'campaigns:manage';
    /** Start, schedule, pause and cancel. */
    case SendCampaigns = 'campaigns:send';

    case AddMember = 'member:add';
    case UpdateMember = 'member:update';
    case RemoveMember = 'member:remove';

    case CreateInvitation = 'invitation:create';
    case CancelInvitation = 'invitation:cancel';
}
