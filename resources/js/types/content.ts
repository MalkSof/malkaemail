export type EmailImage = {
    id: number;
    src: string;
    name: string;
    width: number;
    height: number;
};

/** Key => label, such as first_name => First name. */
export type EmailVariables = Record<string, string>;

export type CampaignCounts = Record<
    | 'pending'
    | 'sent'
    | 'failed'
    | 'uncertain'
    | 'skipped'
    | 'cancelled'
    | 'delivered'
    | 'opened'
    | 'clicked'
    | 'bounced'
    | 'complained'
    | 'unsubscribed',
    number
>;

export type CampaignSummary = {
    id: number;
    name: string;
    subject: string;
    status:
        | 'draft'
        | 'scheduled'
        | 'preparing'
        | 'sending'
        | 'paused'
        | 'completed'
        | 'cancelled';
    statusLabel: string;
    hasProblem: boolean;
    recipients: number;
    scheduledAt: string | null;
    startedAt: string | null;
    updatedAt: string;
};
