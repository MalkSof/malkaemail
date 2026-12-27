<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import CampaignStatusBadge from '@/components/CampaignStatusBadge.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PageLinks from '@/components/PageLinks.vue';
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
import { index, show, store } from '@/routes/campaigns';
import type {
    CampaignCounts,
    CampaignSummary,
    Option,
    Paginated,
    Team,
} from '@/types';

type Props = {
    currentTeam: Team;
    campaigns: Paginated<CampaignSummary & { counts: CampaignCounts }>;
    templates: Option[];
    starters: { name: string; label: string }[];
    canManage: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: t('Campaigns'), href: index(props.currentTeam.slug) },
        ],
    }),
});

const creating = ref(props.canManage && props.campaigns.data.length === 0);
const form = useForm({ name: '', design: 'newsletter' });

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
</script>

<template>
    <Head :title="t('Campaigns')" />

    <div class="w-full max-w-5xl space-y-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <Heading
                :title="t('Campaigns')"
                :description="t('Write once and reach all your contacts.')"
            />
            <Button v-if="canManage && !creating" @click="creating = true">
                {{ t('New campaign') }}
            </Button>
        </div>

        <form
            v-if="creating"
            class="grid max-w-xl gap-4 rounded-lg border p-4"
            @submit.prevent="form.submit(store(currentTeam.slug))"
        >
            <div class="grid gap-2">
                <Label for="name">{{ t('Name') }}</Label>
                <Input
                    id="name"
                    v-model="form.name"
                    maxlength="100"
                    :placeholder="t('Only you see it. For example: May offers')"
                    required
                />
                <InputError :message="form.errors.name" />
            </div>
            <div class="grid gap-2">
                <Label for="design">{{ t('Design') }}</Label>
                <select id="design" v-model="form.design" :class="fieldClass">
                    <optgroup v-if="templates.length" :label="t('Templates')">
                        <option
                            v-for="template in templates"
                            :key="template.id"
                            :value="String(template.id)"
                        >
                            {{ template.name }}
                        </option>
                    </optgroup>
                    <optgroup :label="t('Ready to use')">
                        <option
                            v-for="starter in starters"
                            :key="starter.name"
                            :value="starter.name"
                        >
                            {{ starter.label }}
                        </option>
                    </optgroup>
                </select>
                <InputError :message="form.errors.design" />
            </div>
            <div>
                <Button
                    type="submit"
                    data-test="create-campaign"
                    :disabled="form.processing"
                >
                    {{ t('Create campaign') }}
                </Button>
            </div>
        </form>

        <p
            v-if="campaigns.data.length === 0"
            class="text-sm text-muted-foreground"
        >
            {{ t('No campaigns yet.') }}
        </p>
        <ul v-else class="divide-y rounded-lg border text-sm">
            <li v-for="campaign in campaigns.data" :key="campaign.id">
                <Link
                    :href="show([currentTeam.slug, campaign.id])"
                    class="flex flex-wrap items-center justify-between gap-3 p-4 hover:bg-muted/50"
                >
                    <span class="min-w-0">
                        <span class="flex flex-wrap items-center gap-2">
                            <span class="font-medium break-words">
                                {{ campaign.name }}
                            </span>
                            <CampaignStatusBadge :campaign="campaign" />
                        </span>
                        <span class="text-muted-foreground">
                            {{ when(campaign) }}
                        </span>
                    </span>
                    <span
                        v-if="campaign.startedAt"
                        class="flex gap-6 text-right tabular-nums"
                    >
                        <span
                            v-for="item in [
                                {
                                    label: t('Sent emails'),
                                    value: formatNumber(campaign.counts.sent),
                                },
                                {
                                    label: t('Opened'),
                                    value: formatPercent(
                                        campaign.counts.opened,
                                        campaign.counts.sent,
                                    ),
                                },
                                {
                                    label: t('Clicked'),
                                    value: formatPercent(
                                        campaign.counts.clicked,
                                        campaign.counts.sent,
                                    ),
                                },
                            ]"
                            :key="item.label"
                        >
                            <span class="block font-medium">
                                {{ item.value }}
                            </span>
                            <span class="text-xs text-muted-foreground">
                                {{ item.label }}
                            </span>
                        </span>
                    </span>
                </Link>
            </li>
        </ul>
        <PageLinks
            :previous-page-url="campaigns.prev_page_url"
            :next-page-url="campaigns.next_page_url"
        />
    </div>
</template>
