export type DnsRecord = {
    type: string;
    name: string;
    value: string;
    purpose: 'ownership' | 'dkim' | 'spf' | 'dmarc';
};

export type SendingDomain = {
    id: number;
    name: string;
    verified: boolean;
    ownershipVerified: boolean;
    dkimVerified: boolean;
    dmarcFound: boolean;
    inConflict: boolean;
    dkimSelector: string | null;
    checkedAt: string | null;
    records: DnsRecord[];
};

export type ProviderConnection = {
    type: 'ses' | 'smtp';
    label: string;
    region: string | null;
    host: string | null;
    port: number | null;
    username: string | null;
    key: string | null;
    eventsActive: boolean;
    eventsConfirmed: boolean;
};
