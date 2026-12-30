<script setup lang="ts">
import { Link, useForm, usePoll } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import ConfirmButton from '@/components/ConfirmButton.vue';
import ContactsPage from '@/components/ContactsPage.vue';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { fieldClass, formatNumber } from '@/lib/format';
import { t } from '@/lib/i18n';
import { index as campaigns } from '@/routes/campaigns';
import { index as contacts } from '@/routes/contacts';
import {
    cancel,
    errors as errorsFile,
    index,
    resume,
    start,
} from '@/routes/contacts/imports';
import type { Option, Team } from '@/types';

type Props = {
    currentTeam: Team;
    import: {
        id: number;
        name: string;
        status: 'draft' | 'processing' | 'completed' | 'failed' | 'cancelled';
        statusLabel: string;
        columns: string[];
        sample: string[][];
        total: number;
        processed: number;
        created: number;
        existing: number;
        suppressed: number;
        failed: number;
        updatedExisting: boolean;
        canResume: boolean;
    };
    suggested: string[];
    errors_sample: { row: number; email: string | null; problem: string }[];
    customFields: { key: string; name: string }[];
    lists: Option[];
    tags: Option[];
};

const props = defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: t('Contacts'), href: contacts(props.currentTeam.slug) },
            { title: t('Imports'), href: index(props.currentTeam.slug) },
            { title: props.import.name, href: '#' },
        ],
    }),
});

const file = computed(() => props.import);
const target = computed(
    () => [props.currentTeam.slug, props.import.id] as [string, number],
);

const form = useForm({
    mapping: [...props.suggested],
    list: '' as number | '',
    tag: '' as number | '',
    date_order: 'dmy',
    update_existing: false,
    consent: false,
    consent_evidence: '',
});

const { start: startPolling, stop: stopPolling } = usePoll(
    2000,
    { only: ['import', 'errors_sample'] },
    { autoStart: false },
);

watch(
    () => props.import.status,
    (status) => (status === 'processing' ? startPolling() : stopPolling()),
    { immediate: true },
);

const percent = computed(() =>
    Math.round((file.value.processed / Math.max(1, file.value.total)) * 100),
);

const results = computed(() => [
    { label: t('New contacts'), value: file.value.created },
    {
        label: file.value.updatedExisting
            ? t('Already existed, updated')
            : t('Already existed, not changed'),
        value: file.value.existing,
    },
    {
        label: t('Skipped: unsubscribed or blocked'),
        value: file.value.suppressed,
    },
    { label: t('Rows with problems'), value: file.value.failed },
]);
</script>

<template>
    <ContactsPage
        :title="file.name"
        :description="
            t(':count rows', { count: formatNumber(file.total) }) +
            ' · ' +
            file.statusLabel
        "
    >
        <template
            v-if="['draft', 'processing', 'failed'].includes(file.status)"
            #actions
        >
            <ConfirmButton
                variant="outline"
                :label="t('Cancel import')"
                :title="t('Cancel import?')"
                :description="t('Contacts already imported are kept.')"
                :action="cancel(target)"
            />
        </template>

        <form
            v-if="file.status === 'draft'"
            class="space-y-6"
            @submit.prevent="form.submit(start(target))"
        >
            <section class="space-y-3">
                <h2 class="text-lg font-semibold">
                    {{ t('What each column is') }}
                </h2>
                <div class="overflow-x-auto rounded-xl border bg-card">
                    <table class="w-full text-sm">
                        <thead class="border-b text-left text-muted-foreground">
                            <tr>
                                <th class="p-3 font-medium">
                                    {{ t('Column') }}
                                </th>
                                <th
                                    class="hidden p-3 font-medium sm:table-cell"
                                >
                                    {{ t('Example') }}
                                </th>
                                <th class="p-3 font-medium">
                                    {{ t('Save as') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="(column, position) in file.columns"
                                :key="position"
                            >
                                <td class="p-3 font-medium break-words">
                                    {{ column }}
                                </td>
                                <td
                                    class="hidden max-w-60 truncate p-3 text-muted-foreground sm:table-cell"
                                >
                                    {{
                                        file.sample
                                            .map((row) => row[position])
                                            .filter(Boolean)
                                            .slice(0, 3)
                                            .join(' · ')
                                    }}
                                </td>
                                <td class="p-3">
                                    <select
                                        v-model="form.mapping[position]"
                                        :aria-label="column"
                                        :class="fieldClass"
                                        class="min-w-40"
                                    >
                                        <option value="">
                                            {{ t('Do not import') }}
                                        </option>
                                        <option value="email">
                                            {{ t('Email') }}
                                        </option>
                                        <option value="first_name">
                                            {{ t('First name') }}
                                        </option>
                                        <option value="last_name">
                                            {{ t('Last name') }}
                                        </option>
                                        <option
                                            v-for="field in customFields"
                                            :key="field.key"
                                            :value="`field:${field.key}`"
                                        >
                                            {{ field.name }}
                                        </option>
                                        <option value="new">
                                            {{ t('New text field') }}
                                        </option>
                                    </select>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <InputError :message="form.errors.mapping" />
            </section>

            <section class="max-w-2xl space-y-5 rounded-xl border bg-card p-5">
                <h2 class="text-lg font-semibold">
                    {{ t('Where they go and their permission') }}
                </h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div
                        v-for="group in [
                            {
                                key: 'list' as const,
                                label: t('Add to list'),
                                options: lists,
                            },
                            {
                                key: 'tag' as const,
                                label: t('Add tag'),
                                options: tags,
                            },
                        ]"
                        :key="group.key"
                        class="grid gap-2"
                    >
                        <Label :for="group.key">{{ group.label }}</Label>
                        <select
                            :id="group.key"
                            v-model="form[group.key]"
                            :class="fieldClass"
                        >
                            <option value="">{{ t('None') }}</option>
                            <option
                                v-for="option in group.options"
                                :key="option.id"
                                :value="option.id"
                            >
                                {{ option.name }}
                            </option>
                        </select>
                        <InputError :message="form.errors[group.key]" />
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="date_order">{{ t('Format of dates') }}</Label>
                    <select
                        id="date_order"
                        v-model="form.date_order"
                        :class="fieldClass"
                    >
                        <option value="dmy">
                            {{ t('Day/month/year (31/12/2026)') }}
                        </option>
                        <option value="mdy">
                            {{ t('Month/day/year (12/31/2026)') }}
                        </option>
                    </select>
                </div>

                <label class="flex items-start gap-2 text-sm">
                    <input
                        v-model="form.update_existing"
                        type="checkbox"
                        class="mt-1"
                    />
                    {{
                        t(
                            'Update contacts that already exist. Empty cells do not erase anything.',
                        )
                    }}
                </label>

                <div class="grid gap-2">
                    <Label for="consent_evidence">
                        {{ t('How did they agree to receive emails?') }}
                    </Label>
                    <textarea
                        id="consent_evidence"
                        v-model="form.consent_evidence"
                        rows="2"
                        maxlength="1000"
                        :class="fieldClass"
                        :placeholder="t('For example: signed up in the store')"
                        required
                    />
                    <InputError :message="form.errors.consent_evidence" />
                </div>
                <label class="flex items-start gap-2 text-sm">
                    <input
                        v-model="form.consent"
                        type="checkbox"
                        class="mt-1"
                        required
                    />
                    {{
                        t(
                            'All these people gave permission to receive our emails. The list was not bought or taken from the internet.',
                        )
                    }}
                </label>
                <InputError :message="form.errors.consent" />

                <Button type="submit" size="lg" :disabled="form.processing">
                    {{
                        t('Import :count rows', {
                            count: formatNumber(file.total),
                        })
                    }}
                </Button>
            </section>
        </form>

        <template v-else>
            <div v-if="file.status === 'processing'" class="max-w-xl space-y-2">
                <progress
                    class="h-2 w-full"
                    :value="file.processed"
                    :max="file.total"
                    :aria-label="t('Importing')"
                />
                <p class="text-sm text-muted-foreground" aria-live="polite">
                    {{
                        t(':percent% done. You can leave this page.', {
                            percent: String(percent),
                        })
                    }}
                </p>
            </div>

            <Alert v-if="file.canResume">
                <AlertDescription class="space-y-3">
                    <p>
                        {{
                            t(
                                'The import stopped because of an error. It can continue where it was, without repeating rows.',
                            )
                        }}
                    </p>
                    <Button as-child>
                        <Link :href="resume(target)">
                            {{ t('Continue import') }}
                        </Link>
                    </Button>
                </AlertDescription>
            </Alert>

            <Button
                v-if="file.status === 'completed'"
                class="self-start"
                as-child
            >
                <Link
                    :href="campaigns(currentTeam.slug, { query: { new: 1 } })"
                >
                    {{ t('Write to them') }}
                </Link>
            </Button>

            <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div
                    v-for="result in results"
                    :key="result.label"
                    class="rounded-xl border bg-card p-4"
                >
                    <dt class="text-sm text-muted-foreground">
                        {{ result.label }}
                    </dt>
                    <dd class="text-2xl font-semibold">
                        {{ formatNumber(result.value) }}
                    </dd>
                </div>
            </dl>

            <section v-if="errors_sample.length > 0" class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-lg font-semibold">
                        {{ t('Skipped rows') }}
                    </h2>
                    <Button variant="outline" size="sm" as-child>
                        <a :href="errorsFile(target).url">
                            {{ t('Download all') }}
                        </a>
                    </Button>
                </div>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            'Up to 5,000 rows are kept, for 30 days. These are the first ones.',
                        )
                    }}
                </p>
                <ul class="divide-y rounded-xl border bg-card text-sm">
                    <li
                        v-for="error in errors_sample"
                        :key="error.row"
                        class="flex flex-wrap justify-between gap-2 p-3"
                    >
                        <span class="break-all">
                            {{ t('Row :row', { row: String(error.row) }) }} ·
                            {{ error.email || '—' }}
                        </span>
                        <span class="text-muted-foreground">
                            {{ error.problem }}
                        </span>
                    </li>
                </ul>
            </section>
        </template>
    </ContactsPage>
</template>
