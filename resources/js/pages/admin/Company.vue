<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import AbuseReportItem from '@/components/AbuseReportItem.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    fieldClass,
    formatDateTime,
    formatNumber,
    formatPercent,
} from '@/lib/format';
import { t } from '@/lib/i18n';
import { index, show, update } from '@/routes/admin/companies';
import type { AbuseReport, CompanySummary } from '@/types';

type Props = {
    company: CompanySummary & {
        reason: string | null;
        postalAddress: string | null;
        dailyLimit: number | null;
        usedToday: number;
        createdAt: string;
        contacts: number;
        domains: { name: string; verified: boolean }[];
        campaigns: {
            id: number;
            subject: string;
            from: string;
            recipients: number;
            statusLabel: string;
            date: string;
        }[];
    };
    reports: AbuseReport[];
    defaultLimit: number | null;
};

const props = defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: t('Administration'), href: index() },
            { title: props.company.name, href: show(props.company.slug) },
        ],
    }),
});

const form = useForm({
    status: props.company.status === 'pending' ? '' : props.company.status,
    reason: props.company.reason ?? '',
    daily_limit: props.company.dailyLimit?.toString() ?? '',
});

const facts = () => [
    { label: t('Owners'), value: props.company.owners.join(', ') },
    {
        label: t('Created'),
        value: formatDateTime(props.company.createdAt),
    },
    {
        label: t('Postal address'),
        value: props.company.postalAddress ?? t('Missing'),
    },
    {
        label: t('Domains'),
        value:
            props.company.domains
                .map(
                    ({ name, verified }) =>
                        `${name} (${verified ? t('verified') : t('not verified')})`,
                )
                .join(', ') || t('None'),
    },
    { label: t('Contacts'), value: formatNumber(props.company.contacts) },
    {
        label: t('Sent today'),
        value: formatNumber(props.company.usedToday),
    },
    {
        label: t('Sent in 30 days'),
        value: formatNumber(props.company.sent),
    },
    {
        label: t('Bounced'),
        value: `${formatNumber(props.company.bounced)} (${formatPercent(props.company.bounced, props.company.sent)})`,
    },
    {
        label: t('Marked as spam'),
        value: `${formatNumber(props.company.complained)} (${formatPercent(props.company.complained, props.company.sent)})`,
    },
];
</script>

<template>
    <Head :title="company.name" />

    <div class="w-full max-w-5xl space-y-8 p-4">
        <Heading :title="company.name" :description="company.statusLabel" />

        <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
            <div v-for="fact in facts()" :key="fact.label">
                <dt class="text-muted-foreground">{{ fact.label }}</dt>
                <dd class="break-words">{{ fact.value }}</dd>
            </div>
        </dl>

        <form
            class="grid max-w-md gap-4 rounded-lg border p-4"
            @submit.prevent="
                form.submit(update(company.slug), { preserveScroll: true })
            "
        >
            <div class="grid gap-2">
                <Label for="status">{{ t('Can it send campaigns?') }}</Label>
                <select
                    id="status"
                    v-model="form.status"
                    :class="fieldClass"
                    required
                >
                    <option value="" disabled>
                        {{ t('Waiting for approval') }}
                    </option>
                    <option value="active">{{ t('Yes, approved') }}</option>
                    <option value="suspended">{{ t('No, suspended') }}</option>
                </select>
                <InputError :message="form.errors.status" />
            </div>
            <div v-if="form.status === 'suspended'" class="grid gap-2">
                <Label for="reason">{{ t('Reason') }}</Label>
                <Input
                    id="reason"
                    v-model="form.reason"
                    maxlength="200"
                    required
                />
                <p class="text-sm text-muted-foreground">
                    {{ t('The company will read it.') }}
                </p>
                <InputError :message="form.errors.reason" />
            </div>
            <div class="grid gap-2">
                <Label for="daily_limit">{{ t('Emails per day') }}</Label>
                <Input
                    id="daily_limit"
                    v-model="form.daily_limit"
                    type="number"
                    min="0"
                    :placeholder="
                        defaultLimit === null
                            ? t('No limit')
                            : formatNumber(defaultLimit)
                    "
                />
                <InputError :message="form.errors.daily_limit" />
            </div>
            <div>
                <Button type="submit" :disabled="form.processing">
                    {{ t('Save') }}
                </Button>
            </div>
        </form>

        <section v-if="company.campaigns.length" class="space-y-3">
            <h2 class="font-medium">{{ t('Latest campaigns') }}</h2>
            <ul class="divide-y rounded-lg border text-sm">
                <li
                    v-for="campaign in company.campaigns"
                    :key="campaign.id"
                    class="flex flex-wrap justify-between gap-2 p-3"
                >
                    <span class="min-w-0 break-words">
                        {{ campaign.subject }}
                        <span class="block text-muted-foreground">
                            {{ campaign.from }}
                        </span>
                    </span>
                    <span class="text-right text-muted-foreground">
                        {{ campaign.statusLabel }} ·
                        {{ formatNumber(campaign.recipients) }}
                        <span class="block">
                            {{ formatDateTime(campaign.date) }}
                        </span>
                    </span>
                </li>
            </ul>
        </section>

        <section v-if="reports.length" class="space-y-3">
            <h2 class="font-medium">{{ t('Abuse reports') }}</h2>
            <ul class="divide-y rounded-lg border">
                <AbuseReportItem
                    v-for="report in reports"
                    :key="report.id"
                    :report="report"
                />
            </ul>
        </section>
    </div>
</template>
