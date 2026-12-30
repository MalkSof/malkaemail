<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import CampaignStatusBadge from '@/components/CampaignStatusBadge.vue';
import ConfirmButton from '@/components/ConfirmButton.vue';
import PageLinks from '@/components/PageLinks.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatNumber, formatPercent } from '@/lib/format';
import { t } from '@/lib/i18n';
import {
    cancel,
    duplicate,
    index,
    pause,
    resolve,
    resume,
    show,
    unschedule,
} from '@/routes/campaigns';
import { show as contact } from '@/routes/contacts';
import type { CampaignCounts, CampaignSummary, Paginated, Team } from '@/types';

type Props = {
    currentTeam: Team;
    campaign: CampaignSummary & {
        problemLabel: string | null;
        preheader: string | null;
        from: string;
        audience: string | null;
        finishedAt: string | null;
    };
    counts: CampaignCounts;
    links: { url: string; clicks: number }[];
    reportsBounces: boolean;
    filter: keyof CampaignCounts | null;
    people: Paginated<{
        id: number;
        contactId: number | null;
        email: string | null;
        detail: string | null;
    }> | null;
    canSend: boolean;
    canManage: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: t('Campaigns'), href: index(props.currentTeam.slug) },
            { title: props.campaign.name, href: '#' },
        ],
    }),
});

const target = computed(
    () => [props.currentTeam.slug, props.campaign.id] as [string, number],
);

const { start, stop } = usePoll(
    3000,
    { only: ['campaign', 'counts', 'links'] },
    { autoStart: false },
);
watch(
    () => ['preparing', 'sending'].includes(props.campaign.status),
    (active) => (active ? start() : stop()),
    { immediate: true },
);

const done = computed(() => props.campaign.recipients - props.counts.pending);

type Metric = { key: keyof CampaignCounts; label: string };

// From everybody to those who did what the email asked for.
const funnel = computed<Metric[]>(() => [
    { key: 'sent', label: t('Sent emails') },
    ...(props.reportsBounces || props.counts.delivered > 0
        ? [{ key: 'delivered' as const, label: t('Delivered') }]
        : []),
    { key: 'opened', label: t('Opened') },
    { key: 'clicked', label: t('Clicked') },
]);

const losses = computed<Metric[]>(() => [
    { key: 'unsubscribed', label: t('Unsubscribed') },
    ...(props.reportsBounces || props.counts.bounced > 0
        ? [
              { key: 'bounced' as const, label: t('Bounced') },
              { key: 'complained' as const, label: t('Marked as spam') },
          ]
        : []),
]);

const share = (part: number, total: number) =>
    `${total ? Math.min(100, (part / total) * 100) : 0}%`;
const mostClicks = computed(() =>
    Math.max(1, ...props.links.map(({ clicks }) => clicks)),
);

const incidents = computed(() =>
    [
        { key: 'failed' as const, label: t('Rejected by the provider') },
        { key: 'uncertain' as const, label: t('Without confirmation') },
        {
            key: 'skipped' as const,
            label: t('Skipped: unsubscribed or deleted before their turn'),
        },
        { key: 'cancelled' as const, label: t('Cancelled') },
    ].filter(({ key }) => props.counts[key] > 0),
);

const peopleUrl = (filter: string) =>
    show(target.value, { query: { people: filter } });
</script>

<template>
    <Head :title="campaign.name" />

    <div class="mx-auto w-full max-w-5xl space-y-8 px-4 py-6 md:px-8">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 space-y-1">
                <h1
                    class="flex flex-wrap items-center gap-2 text-2xl font-semibold tracking-tight"
                >
                    {{ campaign.name }}
                    <CampaignStatusBadge :campaign="campaign" />
                </h1>
                <p class="text-sm break-words text-muted-foreground">
                    {{ campaign.subject }} · {{ campaign.from }}
                    <template v-if="campaign.audience">
                        · {{ campaign.audience }}
                    </template>
                </p>
                <p
                    v-if="campaign.status === 'scheduled'"
                    class="text-sm text-muted-foreground"
                >
                    {{
                        t('It leaves on :date', {
                            date: formatDateTime(campaign.scheduledAt!),
                        })
                    }}
                </p>
                <p
                    v-else-if="campaign.startedAt"
                    class="text-sm text-muted-foreground"
                >
                    {{
                        t('Sent on :date', {
                            date: formatDateTime(campaign.startedAt),
                        })
                    }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <template v-if="canSend">
                    <Button
                        v-if="campaign.status === 'scheduled'"
                        variant="outline"
                        as-child
                    >
                        <Link as="button" :href="unschedule(target)">
                            {{ t('Do not send, edit') }}
                        </Link>
                    </Button>
                    <Button
                        v-if="campaign.status === 'sending'"
                        variant="outline"
                        as-child
                    >
                        <Link as="button" :href="pause(target)">
                            {{ t('Pause') }}
                        </Link>
                    </Button>
                    <Button v-if="campaign.status === 'paused'" as-child>
                        <Link as="button" :href="resume(target)">
                            {{ t('Resume') }}
                        </Link>
                    </Button>
                    <ConfirmButton
                        v-if="['sending', 'paused'].includes(campaign.status)"
                        variant="outline"
                        :label="t('Cancel campaign')"
                        :title="t('Cancel campaign?')"
                        :description="
                            t(
                                'Those who are missing will not receive it. It cannot be resumed.',
                            )
                        "
                        :action="cancel(target)"
                    />
                </template>
                <Button v-if="canManage" variant="outline" as-child>
                    <Link as="button" :href="duplicate(target)">
                        {{ t('Duplicate') }}
                    </Link>
                </Button>
            </div>
        </header>

        <Alert v-if="campaign.problemLabel" variant="destructive">
            <AlertDescription>{{ campaign.problemLabel }}</AlertDescription>
        </Alert>

        <div
            v-if="['sending', 'paused'].includes(campaign.status)"
            class="space-y-2"
        >
            <progress
                class="h-2 w-full"
                :value="done"
                :max="campaign.recipients"
                :aria-label="t('Sending')"
            />
            <p class="text-sm text-muted-foreground" aria-live="polite">
                {{
                    t(':done of :total', {
                        done: formatNumber(done),
                        total: formatNumber(campaign.recipients),
                    })
                }}
            </p>
        </div>

        <Alert v-if="canSend && counts.uncertain > 0">
            <AlertDescription class="space-y-3">
                <p>
                    {{
                        t(
                            'The connection was lost while sending :count emails and nobody can tell if they left. They are not repeated on their own, so nobody receives them twice.',
                            { count: formatNumber(counts.uncertain) },
                        )
                    }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <Button variant="outline" size="sm" as-child>
                        <Link
                            as="button"
                            :href="resolve(target)"
                            :data="{ action: 'sent' }"
                        >
                            {{ t('Take them as sent') }}
                        </Link>
                    </Button>
                    <ConfirmButton
                        v-if="campaign.status !== 'cancelled'"
                        variant="outline"
                        size="sm"
                        :label="t('Send again')"
                        :title="t('Send them again?')"
                        :description="
                            t('Some people may receive the email twice.')
                        "
                        :action="resolve(target)"
                        :data="{ action: 'retry' }"
                    />
                </div>
            </AlertDescription>
        </Alert>

        <template v-if="campaign.startedAt">
            <section class="space-y-3">
                <h2 class="text-lg font-semibold">{{ t('Results') }}</h2>
                <ul class="divide-y overflow-hidden rounded-xl border bg-card">
                    <li v-for="metric in funnel" :key="metric.key">
                        <Link
                            :href="peopleUrl(metric.key)"
                            preserve-scroll
                            :title="t('See who')"
                            class="grid grid-cols-[1fr_auto] items-center gap-x-4 gap-y-2 px-5 py-4 hover:bg-muted sm:grid-cols-[8rem_1fr_9rem]"
                            :class="{ 'bg-secondary': filter === metric.key }"
                        >
                            <span class="text-sm font-medium">
                                {{ metric.label }}
                            </span>
                            <span
                                class="order-last col-span-2 h-3 overflow-hidden rounded-r bg-secondary sm:order-none sm:col-span-1"
                                aria-hidden="true"
                            >
                                <span
                                    class="block h-full rounded-r bg-primary"
                                    :style="{
                                        width: share(
                                            counts[metric.key],
                                            counts.sent,
                                        ),
                                    }"
                                />
                            </span>
                            <span
                                class="flex items-baseline justify-end gap-2 tabular-nums"
                            >
                                <span
                                    class="text-sm text-muted-foreground"
                                    :data-test="`count-${metric.key}`"
                                >
                                    {{ formatNumber(counts[metric.key]) }}
                                </span>
                                <span
                                    v-if="metric.key !== 'sent'"
                                    class="min-w-16 text-right text-xl font-semibold"
                                >
                                    {{
                                        formatPercent(
                                            counts[metric.key],
                                            counts.sent,
                                        )
                                    }}
                                </span>
                            </span>
                        </Link>
                    </li>
                </ul>
                <ul class="flex flex-wrap gap-2 text-sm">
                    <li v-for="metric in losses" :key="metric.key">
                        <Link
                            :href="peopleUrl(metric.key)"
                            preserve-scroll
                            :title="t('See who')"
                            class="flex gap-2 rounded-full border bg-card px-4 py-1.5 hover:bg-muted"
                            :class="{ 'bg-secondary': filter === metric.key }"
                        >
                            <span class="text-muted-foreground">
                                {{ metric.label }}
                            </span>
                            <span
                                class="font-semibold tabular-nums"
                                :data-test="`count-${metric.key}`"
                            >
                                {{ formatNumber(counts[metric.key]) }}
                            </span>
                        </Link>
                    </li>
                </ul>
            </section>
            <p class="text-sm text-muted-foreground">
                {{
                    t(
                        'Opens are approximate: some programs download the images on their own and others block them. Clicks are more reliable.',
                    )
                }}
                <template v-if="!reportsBounces">
                    {{
                        t(
                            'Your provider does not report deliveries, bounces or complaints.',
                        )
                    }}
                </template>
            </p>

            <ul v-if="incidents.length" class="space-y-1 text-sm">
                <li v-for="incident in incidents" :key="incident.key">
                    <Link
                        :href="peopleUrl(incident.key)"
                        preserve-scroll
                        class="underline"
                    >
                        {{ incident.label }}:
                        {{ formatNumber(counts[incident.key]) }}
                    </Link>
                </li>
            </ul>
        </template>

        <section v-if="people" class="space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-semibold">
                    {{
                        [...funnel, ...losses, ...incidents].find(
                            ({ key }) => key === filter,
                        )?.label
                    }}
                </h2>
                <Button variant="ghost" size="sm" as-child>
                    <Link :href="show(target)" preserve-scroll>
                        {{ t('Close') }}
                    </Link>
                </Button>
            </div>
            <p
                v-if="people.data.length === 0"
                class="text-sm text-muted-foreground"
            >
                {{ t('Nobody for now.') }}
            </p>
            <ul v-else class="divide-y rounded-xl border bg-card text-sm">
                <li
                    v-for="person in people.data"
                    :key="person.id"
                    class="flex justify-between gap-3 p-3"
                >
                    <Link
                        v-if="person.contactId"
                        :href="contact([currentTeam.slug, person.contactId])"
                        class="break-all underline"
                    >
                        {{ person.email }}
                    </Link>
                    <span v-else class="text-muted-foreground">
                        {{ t('Deleted contact') }}
                    </span>
                    <span class="text-muted-foreground">
                        {{ person.detail }}
                    </span>
                </li>
            </ul>
            <PageLinks
                :previous-page-url="people.prev_page_url"
                :next-page-url="people.next_page_url"
            />
        </section>

        <section v-if="links.length" class="space-y-3">
            <h2 class="text-lg font-semibold">{{ t('Links') }}</h2>
            <ul class="divide-y rounded-xl border bg-card text-sm">
                <li
                    v-for="link in links"
                    :key="link.url"
                    class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-2 px-5 py-4"
                >
                    <span
                        class="min-w-0 truncate font-medium"
                        :title="link.url"
                    >
                        {{ link.url }}
                    </span>
                    <span class="whitespace-nowrap tabular-nums">
                        {{
                            t(':count people', {
                                count: formatNumber(link.clicks),
                            })
                        }}
                    </span>
                    <span
                        class="col-span-2 h-2 overflow-hidden rounded-r bg-secondary"
                        aria-hidden="true"
                    >
                        <span
                            class="block h-full rounded-r bg-primary"
                            :style="{ width: share(link.clicks, mostClicks) }"
                        />
                    </span>
                </li>
            </ul>
        </section>
    </div>
</template>
