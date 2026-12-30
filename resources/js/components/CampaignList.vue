<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import CampaignStatusBadge from '@/components/CampaignStatusBadge.vue';
import { formatDateTime, formatNumber, formatPercent } from '@/lib/format';
import { t } from '@/lib/i18n';
import { show } from '@/routes/campaigns';
import type { CampaignCounts, CampaignSummary } from '@/types';

type Campaign = CampaignSummary & { counts: CampaignCounts };

defineProps<{ campaigns: Campaign[]; teamSlug: string }>();

const when = (campaign: CampaignSummary) => {
    if (campaign.status === 'scheduled' && campaign.scheduledAt) {
        return t('It leaves on :date', {
            date: formatDateTime(campaign.scheduledAt),
        });
    }

    return campaign.startedAt
        ? t('Sent on :date', { date: formatDateTime(campaign.startedAt) })
        : t('Changed on :date', { date: formatDateTime(campaign.updatedAt) });
};

const numbers = ({ counts }: Campaign) => [
    { label: t('Sent emails'), value: formatNumber(counts.sent) },
    { label: t('Opened'), value: formatPercent(counts.opened, counts.sent) },
    { label: t('Clicked'), value: formatPercent(counts.clicked, counts.sent) },
];
</script>

<template>
    <ul class="divide-y overflow-hidden rounded-xl border bg-card text-sm">
        <li v-for="campaign in campaigns" :key="campaign.id">
            <Link
                :href="show([teamSlug, campaign.id])"
                class="flex flex-col gap-3 px-5 py-4 hover:bg-muted sm:flex-row sm:items-center sm:justify-between"
            >
                <span class="min-w-0 space-y-0.5">
                    <span class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold break-words">
                            {{ campaign.name }}
                        </span>
                        <CampaignStatusBadge :campaign="campaign" />
                    </span>
                    <span class="block text-muted-foreground">
                        {{ when(campaign) }}
                    </span>
                </span>
                <span
                    v-if="campaign.startedAt"
                    class="grid grid-cols-3 gap-4 tabular-nums sm:w-72 sm:text-right"
                >
                    <span v-for="item in numbers(campaign)" :key="item.label">
                        <span class="block text-base font-semibold">
                            {{ item.value }}
                        </span>
                        <span class="text-xs text-muted-foreground">
                            {{ item.label }}
                        </span>
                    </span>
                </span>
                <span
                    v-else-if="campaign.status === 'draft'"
                    class="font-medium text-primary"
                >
                    {{ t('Continue editing') }}
                </span>
            </Link>
        </li>
    </ul>
</template>
