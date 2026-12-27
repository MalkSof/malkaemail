<script setup lang="ts">
import { Head, router, useForm, useHttp } from '@inertiajs/vue3';
import {
    computed,
    defineAsyncComponent,
    ref,
    useTemplateRef,
    watch,
} from 'vue';
import ConfirmButton from '@/components/ConfirmButton.vue';
import EmailPreview from '@/components/EmailPreview.vue';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { fieldClass, formatNumber } from '@/lib/format';
import { t } from '@/lib/i18n';
import { audience, destroy, index, start, update } from '@/routes/campaigns';
import type { EmailVariables, Option, Team } from '@/types';

// It is heavy, so it is only downloaded when the design is opened.
const EmailEditor = defineAsyncComponent(
    () => import('@/components/EmailEditor.vue'),
);

type AudienceKind = 'list' | 'tag' | 'segment';

type Props = {
    currentTeam: Team;
    campaign: {
        id: number;
        name: string;
        subject: string;
        preheader: string | null;
        from_name: string;
        from_email: string;
        reply_to: string | null;
        audience_type: 'all' | AudienceKind | null;
        audience_id: number | null;
        mjml: string;
        problemLabel: string | null;
        ready: boolean;
    };
    variables: EmailVariables;
    domains: string[];
    audiences: Record<AudienceKind, Option[]>;
    canSend: boolean;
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

const target = [props.currentTeam.slug, props.campaign.id] as [string, number];
const tab = ref<'details' | 'design'>('details');
const designOpened = ref(false);
const editor = useTemplateRef<{ getMjml: () => Promise<string> }>('editor');
const unsaved = useUnsavedChanges();

const form = useForm({
    name: props.campaign.name,
    subject: props.campaign.subject,
    preheader: props.campaign.preheader ?? '',
    from_name: props.campaign.from_name,
    from_email: props.campaign.from_email,
    reply_to: props.campaign.reply_to ?? '',
    audience_type: props.campaign.audience_type ?? '',
    audience_id: props.campaign.audience_id,
    mjml: props.campaign.mjml,
});

// "list:3" in a single select is easier than two dependent ones.
const audienceChoice = computed({
    get: () =>
        form.audience_id === null
            ? form.audience_type
            : `${form.audience_type}:${form.audience_id}`,
    set: (value: string) => {
        const [type, id] = value.split(':');
        form.audience_type = type as typeof form.audience_type;
        form.audience_id = id ? Number(id) : null;
    },
});

const kinds: { key: AudienceKind; label: string }[] = [
    { key: 'list', label: t('Lists') },
    { key: 'tag', label: t('Tags') },
    { key: 'segment', label: t('Segments') },
];

const counter = useHttp<{ type: string; id: number | null }, { count: number }>(
    { type: '', id: null },
);
const count = ref<number | null>(null);

watch(
    audienceChoice,
    () => {
        count.value = null;

        if (form.audience_type) {
            counter.type = form.audience_type;
            counter.id = form.audience_id;
            void counter.submit(audience(props.currentTeam.slug), {
                onSuccess: (result) => (count.value = result.count),
            });
        }
    },
    { immediate: true },
);

function openDesign() {
    tab.value = 'design';
    designOpened.value = true;
}

const mjml = async () => (await editor.value?.getMjml()) ?? form.mjml;

async function save(afterwards?: () => void) {
    form.mjml = await mjml();
    form.submit(update(target), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            unsaved.value = false;
            afterwards?.();
        },
        onError: (errors) => {
            if (!errors.mjml) {
                tab.value = 'details';
            }
        },
    });
}

const sending = ref(false);
const scheduling = ref(false);
const date = ref('');
const sendError = ref('');
const processing = ref(false);

function send() {
    sendError.value = '';
    router.visit(start(target), {
        data: scheduling.value
            ? { scheduled_at: new Date(date.value).toISOString() }
            : {},
        onStart: () => (processing.value = true),
        onFinish: () => (processing.value = false),
        onError: (errors) => (sendError.value = Object.values(errors)[0] ?? ''),
    });
}
</script>

<template>
    <Head :title="campaign.name" />

    <div class="flex h-[calc(100svh-5rem)] min-h-[36rem] flex-col gap-3 p-4">
        <div class="flex flex-wrap items-center gap-2">
            <div class="flex gap-1" role="tablist">
                <Button
                    type="button"
                    role="tab"
                    :aria-selected="tab === 'details'"
                    :variant="tab === 'details' ? 'secondary' : 'ghost'"
                    @click="tab = 'details'"
                >
                    {{ t('Details') }}
                </Button>
                <Button
                    type="button"
                    role="tab"
                    data-test="open-design"
                    :aria-selected="tab === 'design'"
                    :variant="tab === 'design' ? 'secondary' : 'ghost'"
                    @click="openDesign"
                >
                    {{ t('Design') }}
                </Button>
            </div>
            <span class="flex-1 text-right text-sm text-muted-foreground">
                {{ unsaved ? t('Unsaved changes') : '' }}
            </span>
            <EmailPreview
                :content="
                    async () => ({
                        mjml: await mjml(),
                        subject: form.subject,
                        preheader: form.preheader,
                    })
                "
            />
            <Button
                type="button"
                variant="outline"
                data-test="save"
                :disabled="form.processing"
                @click="save()"
            >
                {{ t('Save') }}
            </Button>
            <Button
                v-if="canSend"
                type="button"
                data-test="review"
                :disabled="form.processing"
                @click="save(() => (sending = true))"
            >
                {{ t('Review and send') }}
            </Button>
        </div>
        <InputError :message="form.errors.mjml" />

        <div
            v-show="tab === 'details'"
            class="min-h-0 flex-1 overflow-y-auto"
            @input="unsaved = true"
            @change="unsaved = true"
        >
            <div class="max-w-2xl space-y-6 p-1">
                <Alert v-if="campaign.problemLabel">
                    <AlertDescription>
                        {{ t('To send:') }} {{ campaign.problemLabel }}
                    </AlertDescription>
                </Alert>

                <div class="grid gap-2">
                    <Label for="audience">{{ t('Who receives it') }}</Label>
                    <select
                        id="audience"
                        v-model="audienceChoice"
                        :class="fieldClass"
                    >
                        <option value="" disabled>{{ t('Choose') }}</option>
                        <option value="all">{{ t('All contacts') }}</option>
                        <template v-for="kind in kinds" :key="kind.key">
                            <optgroup
                                v-if="audiences[kind.key].length"
                                :label="kind.label"
                            >
                                <option
                                    v-for="option in audiences[kind.key]"
                                    :key="option.id"
                                    :value="`${kind.key}:${option.id}`"
                                >
                                    {{ option.name }}
                                </option>
                            </optgroup>
                        </template>
                    </select>
                    <p
                        v-if="count !== null"
                        class="text-sm text-muted-foreground"
                    >
                        {{
                            t(
                                'Today they are :count contacts, without the unsubscribed ones.',
                                { count: formatNumber(count) },
                            )
                        }}
                    </p>
                    <InputError
                        :message="
                            form.errors.audience_id ?? form.errors.audience_type
                        "
                    />
                </div>

                <div class="grid gap-2">
                    <Label for="subject">{{ t('Subject') }}</Label>
                    <Input
                        id="subject"
                        v-model="form.subject"
                        maxlength="200"
                    />
                    <p class="text-sm text-muted-foreground">
                        {{ t('You can use data of the contact:') }}
                        <button
                            v-for="(label, key) in variables"
                            :key="key"
                            type="button"
                            class="mr-2 underline"
                            @click="
                                form.subject += `{{${key}}}`;
                                unsaved = true;
                            "
                        >
                            {{ label }}
                        </button>
                    </p>
                    <InputError :message="form.errors.subject" />
                </div>

                <div class="grid gap-2">
                    <Label for="preheader">{{ t('Summary') }}</Label>
                    <Input
                        id="preheader"
                        v-model="form.preheader"
                        maxlength="200"
                    />
                    <p class="text-sm text-muted-foreground">
                        {{ t('It appears next to the subject, in the inbox.') }}
                    </p>
                    <InputError :message="form.errors.preheader" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid content-start gap-2">
                        <Label for="from_name">{{ t('Sender name') }}</Label>
                        <Input
                            id="from_name"
                            v-model="form.from_name"
                            maxlength="100"
                        />
                        <InputError :message="form.errors.from_name" />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label for="from_email">{{ t('Sender email') }}</Label>
                        <Input
                            id="from_email"
                            v-model="form.from_email"
                            type="email"
                            maxlength="254"
                            :placeholder="
                                domains[0] ? `hola@${domains[0]}` : ''
                            "
                        />
                        <InputError :message="form.errors.from_email" />
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="reply_to">
                        {{ t('Receive the answers at another address') }}
                    </Label>
                    <Input
                        id="reply_to"
                        v-model="form.reply_to"
                        type="email"
                        maxlength="254"
                        :placeholder="t('Optional')"
                    />
                    <InputError :message="form.errors.reply_to" />
                </div>

                <div class="grid gap-2">
                    <Label for="name">{{ t('Campaign name') }}</Label>
                    <Input
                        id="name"
                        v-model="form.name"
                        maxlength="100"
                        required
                    />
                    <InputError :message="form.errors.name" />
                </div>

                <ConfirmButton
                    variant="outline"
                    :label="t('Delete')"
                    :title="t('Delete :name?', { name: campaign.name })"
                    :description="t('It cannot be recovered.')"
                    :action="destroy(target)"
                />
            </div>
        </div>

        <div v-show="tab === 'design'" class="flex min-h-0 flex-1">
            <EmailEditor
                v-if="designOpened"
                ref="editor"
                :mjml="campaign.mjml"
                :variables="variables"
                @change="unsaved = true"
            />
        </div>
    </div>

    <Dialog v-model:open="sending">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ t('Review and send') }}</DialogTitle>
                <DialogDescription>
                    {{ form.subject }}
                </DialogDescription>
            </DialogHeader>
            <p v-if="!campaign.ready" role="alert" class="text-sm text-red-600">
                {{ campaign.problemLabel }}
            </p>
            <template v-else>
                <p class="text-sm">
                    {{
                        t(
                            'It will be sent to :count contacts from :from. Once it starts, what was sent cannot be taken back.',
                            {
                                count: formatNumber(count ?? 0),
                                from: form.from_email,
                            },
                        )
                    }}
                </p>
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="scheduling" type="checkbox" />
                    {{ t('Send it later') }}
                </label>
                <div v-if="scheduling" class="grid gap-2">
                    <Label for="date">{{ t('Date and time') }}</Label>
                    <Input
                        id="date"
                        v-model="date"
                        type="datetime-local"
                        required
                    />
                </div>
                <InputError :message="sendError" />
            </template>
            <DialogFooter>
                <Button
                    type="button"
                    data-test="start"
                    :disabled="
                        !campaign.ready || processing || (scheduling && !date)
                    "
                    @click="send"
                >
                    {{ scheduling ? t('Schedule') : t('Send now') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
