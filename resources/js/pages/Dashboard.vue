<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CircleCheck, Circle } from '@lucide/vue';
import { computed } from 'vue';
import CampaignStatusBadge from '@/components/CampaignStatusBadge.vue';
import PendingInvitationsModal from '@/components/PendingInvitationsModal.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { formatNumber, formatPercent } from '@/lib/format';
import { t } from '@/lib/i18n';
import { dashboard } from '@/routes';
import { index as campaignsIndex, show } from '@/routes/campaigns';
import { index as contacts } from '@/routes/contacts';
import { edit, sending } from '@/routes/teams';
import type {
    CampaignCounts,
    CampaignSummary,
    DashboardInvitation,
    Team,
} from '@/types';

type Step = 'provider' | 'domain' | 'address' | 'contacts' | 'campaign';

const props = defineProps<{
    currentTeam: Team;
    pendingInvitations?: DashboardInvitation[];
    notice: string | null;
    steps: Partial<Record<Step, boolean>> | null;
    canManageSending: boolean;
    numbers: {
        contacts: number;
        sent: number;
        opened: number;
        clicked: number;
    };
    campaigns: (CampaignSummary & { counts: CampaignCounts })[];
}>();

defineOptions({
    layout: (props: { currentTeam?: Team | null }) => ({
        breadcrumbs: [
            {
                title: t('Dashboard'),
                href: props.currentTeam
                    ? dashboard(props.currentTeam.slug)
                    : '/',
            },
        ],
    }),
});

const slug = props.currentTeam.slug;

const steps = computed(() => {
    const texts: Record<Step, { title: string; help: string; href: string }> = {
        provider: {
            title: t('Connect how you send'),
            help: t('Amazon SES or the SMTP of your provider.'),
            href: sending(slug).url,
        },
        domain: {
            title: t('Verify your domain'),
            help: t('So your emails arrive with your name and not as spam.'),
            href: sending(slug).url,
        },
        address: {
            title: t('Add your postal address'),
            help: t('The law of many countries requires it in every campaign.'),
            href: edit(slug).url,
        },
        contacts: {
            title: t('Bring your contacts'),
            help: t('Import a file from Excel, Brevo or Mailchimp.'),
            href: contacts(slug).url,
        },
        campaign: {
            title: t('Send your first campaign'),
            help: t('Choose a design, change the texts and send.'),
            href: campaignsIndex(slug).url,
        },
    };

    return Object.entries(props.steps ?? {}).map(([key, done]) => ({
        key,
        done,
        ...texts[key as Step],
        // Only the owner can open the technical pages.
        blocked:
            !props.canManageSending &&
            ['provider', 'domain', 'address'].includes(key),
    }));
});

const numbers = computed(() => [
    {
        label: t('Contacts who receive your emails'),
        value: formatNumber(props.numbers.contacts),
    },
    {
        label: t('Sent in 30 days'),
        value: formatNumber(props.numbers.sent),
    },
    {
        label: t('Opened'),
        value: formatPercent(props.numbers.opened, props.numbers.sent),
    },
    {
        label: t('Clicked'),
        value: formatPercent(props.numbers.clicked, props.numbers.sent),
    },
]);
</script>

<template>
    <Head :title="t('Dashboard')" />

    <PendingInvitationsModal
        v-if="pendingInvitations && pendingInvitations.length > 0"
        :invitations="pendingInvitations"
    />

    <div class="w-full max-w-5xl space-y-8 p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">{{ currentTeam.name }}</h1>
            <Button as-child>
                <Link :href="campaignsIndex(slug)">
                    {{ t('Go to campaigns') }}
                </Link>
            </Button>
        </div>

        <Alert v-if="notice">
            <AlertDescription>{{ notice }}</AlertDescription>
        </Alert>

        <section v-if="steps.length" class="space-y-3">
            <h2 class="font-medium">{{ t('First steps') }}</h2>
            <ol class="divide-y rounded-lg border">
                <li v-for="step in steps" :key="step.key">
                    <component
                        :is="step.blocked ? 'div' : Link"
                        :href="step.blocked ? undefined : step.href"
                        class="flex items-center gap-3 p-4 text-sm"
                        :class="{ 'hover:bg-muted/50': !step.blocked }"
                    >
                        <component
                            :is="step.done ? CircleCheck : Circle"
                            class="size-5 shrink-0"
                            :class="
                                step.done
                                    ? 'text-green-600'
                                    : 'text-muted-foreground'
                            "
                            :aria-label="step.done ? t('Done') : t('Pending')"
                        />
                        <span>
                            <span
                                class="block font-medium"
                                :class="{
                                    'text-muted-foreground line-through':
                                        step.done,
                                }"
                            >
                                {{ step.title }}
                            </span>
                            <span
                                v-if="!step.done"
                                class="text-muted-foreground"
                            >
                                {{
                                    step.blocked
                                        ? t('The owner of the company does it.')
                                        : step.help
                                }}
                            </span>
                        </span>
                    </component>
                </li>
            </ol>
        </section>

        <ul class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <li
                v-for="number in numbers"
                :key="number.label"
                class="rounded-lg border p-4"
            >
                <span class="text-sm text-muted-foreground">
                    {{ number.label }}
                </span>
                <span class="block text-2xl font-semibold tabular-nums">
                    {{ number.value }}
                </span>
            </li>
        </ul>

        <section v-if="campaigns.length" class="space-y-3">
            <h2 class="font-medium">{{ t('Latest campaigns') }}</h2>
            <ul class="divide-y rounded-lg border text-sm">
                <li v-for="campaign in campaigns" :key="campaign.id">
                    <Link
                        :href="show([slug, campaign.id])"
                        class="flex flex-wrap items-center justify-between gap-3 p-4 hover:bg-muted/50"
                    >
                        <span class="flex flex-wrap items-center gap-2">
                            <span class="font-medium break-words">
                                {{ campaign.name }}
                            </span>
                            <CampaignStatusBadge :campaign="campaign" />
                        </span>
                        <span
                            v-if="campaign.startedAt"
                            class="text-muted-foreground tabular-nums"
                        >
                            {{
                                t(':sent sent, :opened opened', {
                                    sent: formatNumber(campaign.counts.sent),
                                    opened: formatPercent(
                                        campaign.counts.opened,
                                        campaign.counts.sent,
                                    ),
                                })
                            }}
                        </span>
                    </Link>
                </li>
            </ul>
        </section>
    </div>
</template>
