<?php

namespace App\Enums;

/** Why a campaign stopped or could not start without anybody asking. */
enum CampaignProblem: string
{
    case NotAllowed = 'not_allowed';
    case NoPostalAddress = 'no_postal_address';
    case NoProvider = 'no_provider';
    case NoDomain = 'no_domain';
    case NoAudience = 'no_audience';
    case Incomplete = 'incomplete';
    case InvalidDesign = 'invalid_design';
    case ProviderFailing = 'provider_failing';
    case Rejections = 'rejections';
    case Bounces = 'bounces';
    case Complaints = 'complaints';

    public function label(): string
    {
        return match ($this) {
            self::NotAllowed => __('This company cannot send campaigns yet.'),
            self::NoPostalAddress => __('Add the postal address of the company in its settings.'),
            self::NoProvider => __('Connect a provider to send.'),
            self::NoDomain => __('The domain of the sender is not verified.'),
            self::NoAudience => __('Nobody in the audience can receive emails.'),
            self::Incomplete => __('Complete the subject, the sender and the audience.'),
            self::InvalidDesign => __('The design is not valid. Open it and check it.'),
            self::ProviderFailing => __('The provider is not accepting emails. Check the connection and resume.'),
            self::Rejections => __('The provider rejected many emails in a row. Check the sender and the content.'),
            self::Bounces => __('Too many addresses do not exist. Clean your list before you continue.'),
            self::Complaints => __('Too many people marked your emails as spam. Review who you write to.'),
        };
    }
}
