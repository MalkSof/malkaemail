<?php

namespace App\Enums;

enum AuditAction: string
{
    case Registered = 'auth.registered';
    case LoggedIn = 'auth.logged_in';
    case LoginFailed = 'auth.login_failed';
    case LoggedOut = 'auth.logged_out';
    case PasswordChanged = 'auth.password_changed';
    case TwoFactorEnabled = 'auth.two_factor_enabled';
    case TwoFactorDisabled = 'auth.two_factor_disabled';

    case TeamCreated = 'team.created';
    case TeamUpdated = 'team.updated';
    case TeamDeleted = 'team.deleted';
    case MemberInvited = 'member.invited';
    case InvitationCancelled = 'member.invitation_cancelled';
    case MemberJoined = 'member.joined';
    case MemberLeft = 'member.left';
    case MemberRoleChanged = 'member.role_changed';
    case MemberRemoved = 'member.removed';

    case ProviderConnected = 'provider.connected';
    case ProviderDisconnected = 'provider.disconnected';
    case EventsActivated = 'provider.events_activated';
    case DomainAdded = 'domain.added';
    case DomainVerified = 'domain.verified';
    case DomainLost = 'domain.lost';
    case DomainRemoved = 'domain.removed';

    case ContactCreated = 'contact.created';
    case ContactUpdated = 'contact.updated';
    case ContactDeleted = 'contact.deleted';
    case ContactsExported = 'contact.exported';
    case ImportStarted = 'import.started';
    case ImportCancelled = 'import.cancelled';
    case SuppressionAdded = 'suppression.added';
    case SuppressionRemoved = 'suppression.removed';
    case GroupCreated = 'group.created';
    case GroupUpdated = 'group.updated';
    case GroupDeleted = 'group.deleted';

    case TemplateCreated = 'template.created';
    case TemplateUpdated = 'template.updated';
    case TemplateDeleted = 'template.deleted';
    case ImageDeleted = 'image.deleted';

    case CampaignCreated = 'campaign.created';
    case CampaignUpdated = 'campaign.updated';
    case CampaignDeleted = 'campaign.deleted';
    case CampaignStarted = 'campaign.started';
    case CampaignScheduled = 'campaign.scheduled';
    case CampaignUnscheduled = 'campaign.unscheduled';
    case CampaignPaused = 'campaign.paused';
    case CampaignResumed = 'campaign.resumed';
    case CampaignCancelled = 'campaign.cancelled';
    case UncertainResolved = 'campaign.uncertain_resolved';

    case SendingApproved = 'sending.approved';
    case SendingSuspended = 'sending.suspended';
    case DailyLimitChanged = 'sending.daily_limit_changed';
    case AdministratorChanged = 'auth.administrator_changed';

    public function label(): string
    {
        return match ($this) {
            self::Registered => __('Account created'),
            self::LoggedIn => __('Logged in'),
            self::LoginFailed => __('Failed login attempt'),
            self::LoggedOut => __('Logged out'),
            self::PasswordChanged => __('Password changed'),
            self::TwoFactorEnabled => __('Two-factor authentication enabled'),
            self::TwoFactorDisabled => __('Two-factor authentication disabled'),
            self::TeamCreated => __('Team created'),
            self::TeamUpdated => __('Team updated'),
            self::TeamDeleted => __('Team deleted'),
            self::MemberInvited => __('Member invited'),
            self::InvitationCancelled => __('Invitation cancelled'),
            self::MemberJoined => __('Member joined'),
            self::MemberLeft => __('Member left'),
            self::MemberRoleChanged => __('Member role changed'),
            self::MemberRemoved => __('Member removed'),
            self::ProviderConnected => __('Provider connected'),
            self::ProviderDisconnected => __('Provider disconnected'),
            self::EventsActivated => __('Bounce reception activated'),
            self::DomainAdded => __('Domain added'),
            self::DomainVerified => __('Domain verified'),
            self::DomainLost => __('Domain lost its verification'),
            self::DomainRemoved => __('Domain removed'),
            self::ContactCreated => __('Contact created'),
            self::ContactUpdated => __('Contact updated'),
            self::ContactDeleted => __('Contact deleted'),
            self::ContactsExported => __('Contacts exported'),
            self::ImportStarted => __('Import started'),
            self::ImportCancelled => __('Import cancelled'),
            self::SuppressionAdded => __('Addresses blocked'),
            self::SuppressionRemoved => __('Address unblocked'),
            self::GroupCreated => __('List, tag, field or segment created'),
            self::GroupUpdated => __('List, tag, field or segment changed'),
            self::GroupDeleted => __('List, tag, field or segment deleted'),
            self::TemplateCreated => __('Template created'),
            self::TemplateUpdated => __('Template changed'),
            self::TemplateDeleted => __('Template deleted'),
            self::ImageDeleted => __('Image deleted'),
            self::CampaignCreated => __('Campaign created'),
            self::CampaignUpdated => __('Campaign changed'),
            self::CampaignDeleted => __('Campaign deleted'),
            self::CampaignStarted => __('Campaign started'),
            self::CampaignScheduled => __('Campaign scheduled'),
            self::CampaignUnscheduled => __('Schedule cancelled'),
            self::CampaignPaused => __('Campaign paused'),
            self::CampaignResumed => __('Campaign resumed'),
            self::CampaignCancelled => __('Campaign cancelled'),
            self::UncertainResolved => __('Uncertain emails resolved'),
            self::SendingApproved => __('Sending approved'),
            self::SendingSuspended => __('Sending suspended'),
            self::DailyLimitChanged => __('Daily limit changed'),
            self::AdministratorChanged => __('Administrator of the server changed'),
        };
    }
}
