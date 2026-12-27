export type CompanySummary = {
    name: string;
    slug: string;
    status: 'active' | 'pending' | 'suspended';
    statusLabel: string;
    owners: string[];
    atRisk: boolean;
    sent: number;
    bounced: number;
    complained: number;
};

export type AbuseReport = {
    id: number;
    company: { name: string; slug: string; deleted_at: string | null } | null;
    campaignId: number | null;
    email: string | null;
    message: string;
    resolved: boolean;
    date: string;
};
