<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, Check, Send } from '@lucide/vue';
import { computed } from 'vue';
import CampaignList from '@/components/CampaignList.vue';
import EmptyState from '@/components/EmptyState.vue';
import PendingInvitationsModal from '@/components/PendingInvitationsModal.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { formatNumber, formatPercent } from '@/lib/format';
import { t } from '@/lib/i18n';
import { dashboard } from '@/routes';
import { index as campaignsIndex } from '@/routes/campaigns';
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
const newCampaign = campaignsIndex(slug, { query: { new: 1 } });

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
            href: newCampaign.url,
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

const doneSteps = computed(() => steps.value.filter(({ done }) => done).length);
const nextStep = computed(() =>
    steps.value.find(({ done, blocked }) => !done && !blocked),
);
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

    <div class="mx-auto w-full max-w-5xl space-y-8 px-4 py-6 md:px-8">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold tracking-tight">
                {{ currentTeam.name }}
            </h1>
            <Button v-if="currentTeam.role !== 'viewer'" as-child>
                <Link :href="newCampaign">
                    {{ t('New campaign') }}
                </Link>
            </Button>
        </div>

        <Alert
            v-if="notice"
            class="border-transparent bg-warning-soft text-warning"
        >
            <AlertDescription class="text-warning">
                {{ notice }}
            </AlertDescription>
        </Alert>

        <section
            v-if="steps.length"
            class="overflow-hidden rounded-xl border bg-card"
        >
            <header class="space-y-3 bg-secondary p-5">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 class="text-lg font-semibold">
                        {{ t('First steps') }}
                    </h2>
                    <span class="text-sm text-muted-foreground tabular-nums">
                        {{
                            t(':done of :total', {
                                done: String(doneSteps),
                                total: String(steps.length),
                            })
                        }}
                    </span>
                </div>
                <div class="flex gap-1.5" aria-hidden="true">
                    <span
                        v-for="(step, number) in steps"
                        :key="step.key"
                        class="h-1.5 flex-1 rounded-full"
                        :class="number < doneSteps ? 'bg-primary' : 'bg-input'"
                    />
                </div>
            </header>
            <ol class="divide-y">
                <li
                    v-for="(step, number) in steps"
                    :key="step.key"
                    class="flex flex-wrap items-center gap-x-4 gap-y-3 px-5 py-4 text-sm"
                >
                    <span
                        class="flex size-7 shrink-0 items-center justify-center rounded-full text-xs font-semibold"
                        :class="
                            step.done
                                ? 'bg-success-soft text-success'
                                : step === nextStep
                                  ? 'bg-primary text-primary-foreground'
                                  : 'border text-muted-foreground'
                        "
                    >
                        <Check
                            v-if="step.done"
                            class="size-4"
                            :aria-label="t('Done')"
                        />
                        <template v-else>{{ number + 1 }}</template>
                    </span>
                    <div class="min-w-0 flex-1">
                        <p
                            class="font-medium"
                            :class="{ 'text-muted-foreground': step.done }"
                        >
                            {{ step.title }}
                        </p>
                        <p v-if="!step.done" class="text-muted-foreground">
                            {{
                                step.blocked
                                    ? t('The owner of the company does it.')
                                    : step.help
                            }}
                        </p>
                    </div>
                    <Button
                        v-if="!step.done && !step.blocked"
                        :variant="step === nextStep ? 'default' : 'ghost'"
                        size="sm"
                        as-child
                    >
                        <Link :href="step.href" :aria-label="step.title">
                            {{ step === nextStep ? t('Start') : t('Open') }}
                            <ArrowRight />
                        </Link>
                    </Button>
                </li>
            </ol>
        </section>

        <ul
            v-if="props.numbers.contacts || props.numbers.sent"
            class="grid grid-cols-2 overflow-hidden rounded-xl border bg-border lg:grid-cols-4"
        >
            <li
                v-for="number in numbers"
                :key="number.label"
                class="-mr-px -mb-px flex flex-col justify-between gap-2 border-r border-b bg-card p-5"
            >
                <span class="text-sm text-muted-foreground">
                    {{ number.label }}
                </span>
                <span class="block text-3xl font-semibold tracking-tight">
                    {{ number.value }}
                </span>
            </li>
        </ul>

        <section v-if="campaigns.length" class="space-y-3">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-lg font-semibold">
                    {{ t('Latest campaigns') }}
                </h2>
                <Button variant="ghost" size="sm" as-child>
                    <Link :href="campaignsIndex(slug)">
                        {{ t('See all') }}
                        <ArrowRight />
                    </Link>
                </Button>
            </div>
            <CampaignList :campaigns="campaigns" :team-slug="slug" />
        </section>
        <EmptyState
            v-else-if="!steps.length"
            :icon="Send"
            :title="t('No campaigns yet.')"
        >
            <Button as-child>
                <Link :href="newCampaign">{{ t('New campaign') }}</Link>
            </Button>
        </EmptyState>
    </div>
</template>
