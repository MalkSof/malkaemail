export type Option = { id: number; name: string };

export type CustomField = {
    key: string;
    name: string;
    type: 'text' | 'number' | 'date' | 'boolean';
};

export type SegmentCondition = {
    field: string;
    operator: string;
    value: string | null;
};

export type SegmentRules = {
    match: 'all' | 'any';
    conditions: SegmentCondition[];
};
