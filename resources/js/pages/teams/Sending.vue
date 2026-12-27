<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import SendingDomainCard from '@/components/SendingDomainCard.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { edit, index, sending } from '@/routes/teams';
import { store } from '@/routes/teams/domains';
import { destroy, events, update } from '@/routes/teams/provider';
import type { ProviderConnection, SendingDomain } from '@/types';

type Props = {
    team: { name: string; slug: string };
    ownProvider: boolean;
    connection: ProviderConnection | null;
    capabilities: string[] | null;
    domains: SendingDomain[];
};

const props = defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: t('Teams'), href: index() },
            { title: props.team.name, href: edit(props.team.slug) },
            {
                title: t('Sending and domains'),
                href: sending(props.team.slug),
            },
        ],
    }),
});

const type = ref(props.connection?.type ?? 'ses');
const editing = ref(false);

const reportsBounces = computed(() =>
    props.capabilities?.includes('bounce_events'),
);
const managesDomains = computed(() =>
    props.capabilities?.includes('domain_management'),
);
const selectClass =
    'h-9 w-full rounded-md border border-input bg-background px-3 text-sm';
</script>

<template>
    <Head :title="t('Sending and domains')" />

    <div class="space-y-10">
        <Heading
            variant="small"
            :title="t('Sending and domains')"
            :description="
                t('Choose how your emails are sent and verify your domains')
            "
        />

        <section class="space-y-4">
            <h2 class="font-medium">{{ t('Email provider') }}</h2>

            <p v-if="!ownProvider" class="text-sm text-muted-foreground">
                {{
                    t(
                        'Emails are sent by this platform. You only need to verify your domain.',
                    )
                }}
            </p>

            <div
                v-if="connection"
                class="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-4 text-sm"
            >
                <div>
                    <p class="font-medium">
                        {{
                            t('Connected: :provider', {
                                provider: connection.label,
                            })
                        }}
                    </p>
                    <p class="text-muted-foreground">
                        <template v-if="connection.type === 'ses'">
                            {{ connection.region }} · {{ connection.key }}
                        </template>
                        <template v-else>
                            {{ connection.host }}:{{ connection.port }}
                        </template>
                    </p>
                </div>
                <div class="flex gap-2">
                    <Button variant="outline" @click="editing = !editing">
                        {{ t('Change provider') }}
                    </Button>
                    <Form
                        v-bind="destroy.form(team.slug)"
                        v-slot="{ processing }"
                    >
                        <Button
                            type="submit"
                            variant="outline"
                            :disabled="processing"
                        >
                            {{ t('Disconnect') }}
                        </Button>
                    </Form>
                </div>
            </div>

            <Alert
                v-if="connection?.type === 'ses' && !connection.eventsConfirmed"
            >
                <AlertDescription class="space-y-3">
                    <p>
                        {{
                            connection.eventsActive
                                ? t(
                                      'Waiting for the confirmation of Amazon. If it takes more than a few minutes, try again.',
                                  )
                                : t(
                                      'Let Amazon report deliveries, bounces and complaints, so invalid addresses are blocked on their own.',
                                  )
                        }}
                    </p>
                    <Form
                        v-bind="events.form(team.slug)"
                        v-slot="{ errors, processing }"
                    >
                        <Button
                            type="submit"
                            variant="outline"
                            :disabled="processing"
                        >
                            {{ t('Activate bounce reception') }}
                        </Button>
                        <InputError :message="errors.events" />
                    </Form>
                </AlertDescription>
            </Alert>

            <Alert
                v-else-if="
                    capabilities &&
                    !reportsBounces &&
                    connection?.type !== 'ses'
                "
            >
                <AlertDescription>
                    {{
                        t(
                            'This provider does not report bounces or complaints. Remove invalid addresses yourself to protect your reputation.',
                        )
                    }}
                </AlertDescription>
            </Alert>

            <Form
                v-if="ownProvider && (!connection || editing)"
                v-bind="update.form(team.slug)"
                class="space-y-4"
                v-slot="{ errors, processing }"
                @success="editing = false"
            >
                <p v-if="connection" class="text-sm text-muted-foreground">
                    {{
                        t(
                            'Changing the provider restarts the verification of your domains.',
                        )
                    }}
                </p>
                <div class="grid gap-2">
                    <Label for="type">{{ t('Email provider') }}</Label>
                    <select
                        id="type"
                        v-model="type"
                        name="type"
                        :class="selectClass"
                    >
                        <option value="ses">Amazon SES</option>
                        <option value="smtp">SMTP</option>
                    </select>
                    <InputError :message="errors.type" />
                </div>

                <template v-if="type === 'ses'">
                    <div class="grid gap-2">
                        <Label for="region">{{ t('Region') }}</Label>
                        <Input
                            id="region"
                            name="region"
                            :default-value="connection?.region ?? 'us-east-1'"
                            required
                        />
                        <InputError :message="errors.region" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="key">{{ t('Access key ID') }}</Label>
                        <Input
                            id="key"
                            name="key"
                            autocomplete="off"
                            required
                        />
                        <InputError :message="errors.key" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="secret">{{ t('Secret access key') }}</Label>
                        <Input
                            id="secret"
                            name="secret"
                            type="password"
                            autocomplete="new-password"
                            required
                        />
                        <InputError :message="errors.secret" />
                    </div>
                </template>

                <template v-else>
                    <div class="grid gap-2">
                        <Label for="host">{{ t('Server') }}</Label>
                        <Input
                            id="host"
                            name="host"
                            placeholder="smtp.example.com"
                            :default-value="connection?.host ?? ''"
                            required
                        />
                        <InputError :message="errors.host" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="port">{{ t('Port') }}</Label>
                        <select
                            id="port"
                            name="port"
                            :value="connection?.port ?? 587"
                            :class="selectClass"
                        >
                            <option
                                v-for="port in [587, 465, 2525, 25]"
                                :key="port"
                                :value="port"
                            >
                                {{ port }}
                            </option>
                        </select>
                        <InputError :message="errors.port" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="username">{{ t('Username') }}</Label>
                        <Input
                            id="username"
                            name="username"
                            autocomplete="off"
                            :default-value="connection?.username ?? ''"
                        />
                        <InputError :message="errors.username" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="password">{{ t('Password') }}</Label>
                        <Input
                            id="password"
                            name="password"
                            type="password"
                            autocomplete="new-password"
                            :placeholder="
                                connection?.type === 'smtp'
                                    ? t(
                                          'Leave it empty to keep the current one',
                                      )
                                    : ''
                            "
                        />
                        <InputError :message="errors.password" />
                    </div>
                </template>

                <Button type="submit" :disabled="processing">
                    {{ t('Connect') }}
                </Button>
            </Form>
        </section>

        <section class="space-y-4">
            <h2 class="font-medium">{{ t('Domains') }}</h2>

            <p v-if="!capabilities" class="text-sm text-muted-foreground">
                {{ t('Connect a provider before adding domains.') }}
            </p>

            <Form
                v-else
                v-bind="store.form(team.slug)"
                class="space-y-4"
                reset-on-success
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-2">
                    <Label for="name">{{ t('Domain') }}</Label>
                    <Input
                        id="name"
                        name="name"
                        placeholder="example.com"
                        required
                    />
                    <InputError :message="errors.name" />
                </div>
                <div v-if="!managesDomains" class="grid gap-2">
                    <Label for="dkim_selector">{{ t('DKIM selector') }}</Label>
                    <Input id="dkim_selector" name="dkim_selector" required />
                    <p class="text-sm text-muted-foreground">
                        {{
                            t(
                                'Your SMTP provider shows it in its domain settings.',
                            )
                        }}
                    </p>
                    <InputError :message="errors.dkim_selector" />
                </div>
                <Button type="submit" :disabled="processing">
                    {{ t('Add domain') }}
                </Button>
            </Form>

            <p
                v-if="capabilities && domains.length === 0"
                class="text-sm text-muted-foreground"
            >
                {{ t('No domains yet.') }}
            </p>

            <SendingDomainCard
                v-for="domain in domains"
                :key="domain.id"
                :domain="domain"
                :team-slug="team.slug"
                :needs-selector="!!capabilities && !managesDomains"
            />
        </section>
    </div>
</template>
