<script setup lang="ts">
import { Head, Link, router, useForm, useHttp } from '@inertiajs/vue3';
import {
    Check,
    CircleAlert,
    CircleCheck,
    Monitor,
    Send,
    Smartphone,
} from '@lucide/vue';
import {
    computed,
    defineAsyncComponent,
    ref,
    useTemplateRef,
    watch,
} from 'vue';
import ConfirmButton from '@/components/ConfirmButton.vue';
import EmailPreview from '@/components/EmailPreview.vue';
import InboxPreview from '@/components/InboxPreview.vue';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { fieldClass, formatDateTime, formatNumber } from '@/lib/format';
import { t } from '@/lib/i18n';
import { audience, destroy, index, start, update } from '@/routes/campaigns';
import { index as imports } from '@/routes/contacts/imports';
import { preview } from '@/routes/email';
import { edit as editTeam, sending as sendingSettings } from '@/routes/teams';
import type { EmailVariables, Option, Team } from '@/types';

// It is heavy, so it is only downloaded when the design is opened.
const EmailEditor = defineAsyncComponent(
    () => import('@/components/EmailEditor.vue'),
);

type Step = 'audience' | 'message' | 'design' | 'review';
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
        problem: string | null;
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
const step = ref<Step>('audience');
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

const audienceName = computed(() => {
    if (form.audience_type === 'all') {
        return t('All contacts');
    }

    return form.audience_type
        ? props.audiences[form.audience_type as AudienceKind].find(
              ({ id }) => id === form.audience_id,
          )?.name
        : undefined;
});

const done = computed(() => ({
    audience: !!form.audience_type && count.value !== 0,
    message: !!(form.subject && form.from_name && form.from_email),
    design: designOpened.value && !form.errors.mjml,
    review: false,
}));

const steps = computed(() => [
    { key: 'audience' as const, label: t('Who receives it') },
    { key: 'message' as const, label: t('Subject and sender') },
    { key: 'design' as const, label: t('Design') },
    ...(props.canSend
        ? [{ key: 'review' as const, label: t('Review and send') }]
        : []),
]);
const position = computed(() =>
    steps.value.findIndex(({ key }) => key === step.value),
);
const previous = computed(() => steps.value[position.value - 1]);
const next = computed(() => steps.value[position.value + 1]);

const panel = useTemplateRef<HTMLElement>('panel');

function go(target: Step) {
    // The review is about what was saved, which is what will be sent.
    if (target === 'review') {
        void save(showReview);

        return;
    }

    designOpened.value ||= target === 'design';
    step.value = target;
    panel.value?.scrollTo({ top: 0 });
}

const mjml = async () => (await editor.value?.getMjml()) ?? form.mjml;

const content = async () => ({
    mjml: await mjml(),
    subject: form.subject,
    preheader: form.preheader,
});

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
            if (errors.audience_type || errors.audience_id) {
                step.value = 'audience';
            } else if (errors.mjml) {
                go('design');
            } else if (!errors.name) {
                step.value = 'message';
            }
        },
    });
}

const device = ref<'desktop' | 'phone'>('desktop');
const result = ref('');
const previewer = useHttp<
    { mjml: string; subject: string; preheader: string },
    { html: string }
>({ mjml: '', subject: '', preheader: '' });

function showReview() {
    step.value = 'review';
    Object.assign(previewer, {
        mjml: form.mjml,
        subject: form.subject,
        preheader: form.preheader,
    });
    void previewer.submit(preview(props.currentTeam.slug), {
        onSuccess: ({ html }) => (result.value = html),
    });
}

const summary = computed(() => [
    {
        key: 'audience' as const,
        label: t('Who receives it'),
        value: audienceName.value
            ? `${audienceName.value} · ${t(':count contacts', { count: formatNumber(count.value ?? 0) })}`
            : t('Missing'),
        done: done.value.audience,
    },
    {
        key: 'message' as const,
        label: t('Subject'),
        value: form.subject || t('Missing'),
        done: !!form.subject,
    },
    {
        key: 'message' as const,
        label: t('Sender'),
        value:
            form.from_name && form.from_email
                ? `${form.from_name} <${form.from_email}>`
                : t('Missing'),
        done: !!(form.from_name && form.from_email),
    },
]);

// What is solved outside of the campaign.
const solution = computed(() => {
    switch (props.campaign.problem) {
        case 'no_postal_address':
            return editTeam(props.currentTeam.slug).url;
        case 'no_provider':
        case 'no_domain':
            return sendingSettings(props.currentTeam.slug).url;
        default:
            return null;
    }
});

const timeZone = Intl.DateTimeFormat().resolvedOptions().timeZone;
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

    <div
        class="flex flex-col"
        :class="
            step === 'design'
                ? 'h-[calc(100svh-4rem)] min-h-[40rem] md:h-[calc(100svh-5rem)]'
                : 'flex-1'
        "
    >
        <div class="flex flex-wrap items-center gap-2 border-b px-4 py-3">
            <div class="min-w-40 flex-1">
                <Input
                    v-model="form.name"
                    :aria-label="t('Campaign name')"
                    :title="t('Campaign name')"
                    maxlength="100"
                    required
                    class="max-w-md border-transparent px-2 font-semibold shadow-none hover:border-input md:text-base"
                    @input="unsaved = true"
                />
                <InputError :message="form.errors.name" />
            </div>
            <span
                v-if="unsaved"
                class="text-sm text-muted-foreground"
                role="status"
            >
                {{ t('Unsaved changes') }}
            </span>
            <ConfirmButton
                :label="t('Delete')"
                :title="t('Delete :name?', { name: campaign.name })"
                :description="t('It cannot be recovered.')"
                :action="destroy(target)"
            />
            <Button
                type="button"
                variant="outline"
                data-test="save"
                :disabled="form.processing"
                @click="save()"
            >
                {{ t('Save draft') }}
            </Button>
        </div>

        <nav :aria-label="t('Steps')" class="border-b bg-muted/60 px-4">
            <ol class="mx-auto flex max-w-5xl">
                <li
                    v-for="(item, number) in steps"
                    :key="item.key"
                    class="flex-1 max-sm:has-aria-[current=step]:flex-none"
                >
                    <button
                        type="button"
                        :data-test="`step-${item.key}`"
                        :aria-current="step === item.key ? 'step' : undefined"
                        :aria-label="item.label"
                        class="flex h-full w-full items-center justify-center gap-2 border-b-2 border-transparent px-2 py-3 text-sm text-muted-foreground hover:text-foreground aria-[current=step]:border-primary aria-[current=step]:font-semibold aria-[current=step]:text-foreground"
                        :disabled="form.processing"
                        @click="go(item.key)"
                    >
                        <span
                            class="flex size-6 shrink-0 items-center justify-center rounded-full border text-xs font-semibold tabular-nums"
                            :class="
                                step === item.key
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : done[item.key]
                                      ? 'border-transparent bg-success-soft text-success'
                                      : 'bg-card'
                            "
                        >
                            <Check
                                v-if="done[item.key] && step !== item.key"
                                class="size-3.5"
                                :aria-label="t('Done')"
                            />
                            <template v-else>{{ number + 1 }}</template>
                        </span>
                        <span :class="step !== item.key && 'hidden sm:inline'">
                            {{ item.label }}
                        </span>
                    </button>
                </li>
            </ol>
        </nav>

        <div
            ref="panel"
            class="flex min-h-0 flex-1 flex-col"
            @input="unsaved = true"
            @change="unsaved = true"
        >
            <section
                v-show="step === 'audience'"
                class="mx-auto w-full max-w-2xl space-y-6 px-4 py-8"
            >
                <header class="space-y-1">
                    <h1 class="text-2xl font-semibold tracking-tight">
                        {{ t('Who do you want to write to?') }}
                    </h1>
                    <p class="text-muted-foreground">
                        {{
                            t('Whoever unsubscribed is left out on their own.')
                        }}
                    </p>
                </header>
                <div class="grid gap-2">
                    <Label for="audience">{{ t('Send to') }}</Label>
                    <select
                        id="audience"
                        v-model="audienceChoice"
                        :class="fieldClass"
                        class="h-11 text-base"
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
                    <InputError
                        :message="
                            form.errors.audience_id ?? form.errors.audience_type
                        "
                    />
                </div>
                <div
                    v-if="count !== null"
                    class="rounded-xl border bg-muted/60 p-5"
                    aria-live="polite"
                >
                    <p class="text-3xl font-semibold tabular-nums">
                        {{ formatNumber(count) }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{ t('people would receive it today') }}
                    </p>
                    <Button
                        v-if="count === 0"
                        variant="outline"
                        class="mt-3"
                        as-child
                    >
                        <Link :href="imports(currentTeam.slug)">
                            {{ t('Import contacts') }}
                        </Link>
                    </Button>
                </div>
            </section>

            <section
                v-show="step === 'message'"
                class="mx-auto grid w-full max-w-5xl grid-cols-1 gap-8 px-4 py-8 lg:grid-cols-[minmax(0,1fr)_24rem]"
            >
                <div class="min-w-0 space-y-6">
                    <h1 class="text-2xl font-semibold tracking-tight">
                        {{ t('What they see before opening it') }}
                    </h1>
                    <div class="grid gap-2">
                        <Label for="subject">{{ t('Subject') }}</Label>
                        <Input
                            id="subject"
                            v-model="form.subject"
                            maxlength="200"
                            class="h-11"
                        />
                        <InputError :message="form.errors.subject" />
                        <div
                            class="flex flex-wrap items-center gap-1.5 text-sm"
                        >
                            <span class="text-muted-foreground">
                                {{ t('Add data of the contact:') }}
                            </span>
                            <button
                                v-for="(label, key) in variables"
                                :key="key"
                                type="button"
                                class="rounded-full border bg-card px-2.5 py-0.5 hover:border-primary hover:text-primary"
                                @click="
                                    form.subject += `{{${key}}}`;
                                    unsaved = true;
                                "
                            >
                                + {{ label }}
                            </button>
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label for="preheader">{{ t('Summary') }}</Label>
                        <Input
                            id="preheader"
                            v-model="form.preheader"
                            maxlength="200"
                            :placeholder="t('Optional')"
                        />
                        <p class="text-sm text-muted-foreground">
                            {{
                                t(
                                    'It appears next to the subject, in the inbox.',
                                )
                            }}
                        </p>
                        <InputError :message="form.errors.preheader" />
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid content-start gap-2">
                            <Label for="from_name">{{
                                t('Sender name')
                            }}</Label>
                            <Input
                                id="from_name"
                                v-model="form.from_name"
                                maxlength="100"
                            />
                            <InputError :message="form.errors.from_name" />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="from_email">
                                {{ t('Sender email') }}
                            </Label>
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
                </div>
                <InboxPreview
                    class="lg:sticky lg:top-4 lg:self-start"
                    :from="form.from_name"
                    :subject="form.subject"
                    :preheader="form.preheader"
                    :variables="variables"
                />
            </section>

            <div
                v-show="step === 'design'"
                class="flex min-h-0 flex-1 flex-col gap-2 p-4"
            >
                <InputError :message="form.errors.mjml" />
                <EmailEditor
                    v-if="designOpened"
                    ref="editor"
                    :mjml="campaign.mjml"
                    :variables="variables"
                    @change="unsaved = true"
                />
            </div>
        </div>

        <section
            v-if="step === 'review'"
            class="mx-auto grid w-full max-w-6xl flex-1 grid-cols-1 content-start gap-8 px-4 py-8 lg:grid-cols-[24rem_minmax(0,1fr)]"
        >
            <div class="min-w-0 space-y-5">
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{
                        campaign.ready
                            ? t('Ready to send')
                            : t('Something is missing')
                    }}
                </h1>

                <Alert
                    v-if="campaign.problemLabel"
                    class="border-transparent bg-warning-soft text-warning"
                >
                    <CircleAlert />
                    <AlertDescription class="text-warning">
                        <p>{{ campaign.problemLabel }}</p>
                        <Link
                            v-if="solution"
                            :href="solution"
                            class="font-semibold underline"
                        >
                            {{ t('Solve it') }}
                        </Link>
                    </AlertDescription>
                </Alert>

                <ul class="divide-y rounded-xl border bg-card text-sm">
                    <li
                        v-for="item in summary"
                        :key="item.label"
                        class="flex items-start gap-3 p-4"
                    >
                        <component
                            :is="item.done ? CircleCheck : CircleAlert"
                            class="size-5 shrink-0"
                            :class="item.done ? 'text-success' : 'text-warning'"
                            :aria-label="item.done ? t('Done') : t('Missing')"
                        />
                        <div class="min-w-0 flex-1">
                            <p class="text-muted-foreground">
                                {{ item.label }}
                            </p>
                            <p class="font-medium break-words">
                                {{ item.value }}
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="-my-1"
                            :aria-label="`${t('Edit')}: ${item.label}`"
                            @click="go(item.key)"
                        >
                            {{ t('Edit') }}
                        </Button>
                    </li>
                </ul>

                <fieldset class="grid gap-2" :disabled="!campaign.ready">
                    <legend class="mb-2 text-sm font-medium">
                        {{ t('When does it leave?') }}
                    </legend>
                    <div class="grid grid-cols-2 gap-2">
                        <label
                            v-for="option in [
                                { value: false, label: t('Now') },
                                { value: true, label: t('Later') },
                            ]"
                            :key="option.label"
                            class="flex cursor-pointer items-center gap-2 rounded-lg border bg-card p-3 text-sm font-medium has-checked:border-primary has-checked:ring-1 has-checked:ring-primary has-disabled:opacity-50"
                        >
                            <input
                                v-model="scheduling"
                                type="radio"
                                name="when"
                                :value="option.value"
                            />
                            {{ option.label }}
                        </label>
                    </div>
                    <div v-if="scheduling" class="grid gap-2 pt-2">
                        <Label for="date">{{ t('Date and time') }}</Label>
                        <Input
                            id="date"
                            v-model="date"
                            type="datetime-local"
                            required
                        />
                        <p class="text-sm text-muted-foreground">
                            {{ t('Time of :zone', { zone: timeZone }) }}
                        </p>
                    </div>
                </fieldset>

                <Button
                    type="button"
                    size="lg"
                    class="w-full"
                    data-test="review"
                    :disabled="!campaign.ready || (scheduling && !date)"
                    @click="
                        sendError = '';
                        sending = true;
                    "
                >
                    <Send />
                    {{
                        scheduling
                            ? t('Schedule')
                            : t('Send to :count contacts', {
                                  count: formatNumber(count ?? 0),
                              })
                    }}
                </Button>
            </div>

            <div class="min-w-0 space-y-3">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="flex-1 text-sm font-medium">
                        {{ t('This is how it arrives') }}
                    </h2>
                    <div class="flex rounded-lg border bg-card p-0.5">
                        <Button
                            v-for="item in [
                                {
                                    key: 'desktop' as const,
                                    label: t('Computer'),
                                    icon: Monitor,
                                },
                                {
                                    key: 'phone' as const,
                                    label: t('Phone'),
                                    icon: Smartphone,
                                },
                            ]"
                            :key="item.key"
                            type="button"
                            size="sm"
                            :variant="
                                device === item.key ? 'secondary' : 'ghost'
                            "
                            :aria-pressed="device === item.key"
                            @click="device = item.key"
                        >
                            <component :is="item.icon" />
                            {{ item.label }}
                        </Button>
                    </div>
                    <EmailPreview only-test :content="content" />
                </div>
                <div class="rounded-xl border bg-secondary p-3 sm:p-6">
                    <!-- Without permissions: no scripts, forms or access to the page. -->
                    <iframe
                        sandbox=""
                        :srcdoc="result"
                        :title="t('Preview')"
                        class="mx-auto h-[70vh] w-full rounded-lg bg-white shadow-sm transition-[max-width]"
                        :class="
                            device === 'phone' ? 'max-w-[375px]' : 'max-w-3xl'
                        "
                    />
                </div>
            </div>
        </section>

        <footer
            v-if="step !== 'review'"
            class="sticky bottom-0 z-10 flex flex-wrap items-center gap-2 border-t bg-background px-4 py-3 md:rounded-b-xl"
        >
            <Button
                v-if="previous"
                type="button"
                variant="ghost"
                @click="go(previous.key)"
            >
                {{ t('Back') }}
            </Button>
            <span class="flex-1" />
            <div v-if="step === 'design'" class="hidden gap-2 sm:flex">
                <EmailPreview :content="content" />
            </div>
            <Button
                v-if="next"
                type="button"
                data-test="next"
                :disabled="form.processing"
                @click="go(next.key)"
            >
                {{
                    next.key === 'review' ? t('Review and send') : t('Continue')
                }}
            </Button>
        </footer>
    </div>

    <Dialog v-model:open="sending">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>
                    {{
                        scheduling
                            ? t('Schedule the campaign?')
                            : t('Send the campaign now?')
                    }}
                </DialogTitle>
                <DialogDescription>
                    {{
                        t(
                            'It will be sent to :count contacts from :from. Once it starts, what was sent cannot be taken back.',
                            {
                                count: formatNumber(count ?? 0),
                                from: form.from_email,
                            },
                        )
                    }}
                </DialogDescription>
            </DialogHeader>
            <p
                v-if="scheduling && date"
                class="rounded-lg bg-secondary p-3 text-sm font-medium"
            >
                {{ t('It leaves on :date', { date: formatDateTime(date) }) }}
            </p>
            <InputError :message="sendError" />
            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button variant="secondary">{{ t('Cancel') }}</Button>
                </DialogClose>
                <Button
                    type="button"
                    data-test="start"
                    :disabled="processing"
                    @click="send"
                >
                    {{ scheduling ? t('Schedule') : t('Send now') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
