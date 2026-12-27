<script setup lang="ts">
import { useForm, useHttp } from '@inertiajs/vue3';
import ContactsPage from '@/components/ContactsPage.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { fieldClass, formatNumber } from '@/lib/format';
import { t } from '@/lib/i18n';
import { index as contacts } from '@/routes/contacts';
import { index, preview, store, update } from '@/routes/contacts/segments';
import type { Option, SegmentCondition, SegmentRules, Team } from '@/types';
import { ref, watch } from 'vue';

type Props = {
    currentTeam: Team;
    segment: { id: number; name: string; rules: SegmentRules } | null;
    fields: { key: string; label: string; type: string }[];
    operators: Record<string, string[]>;
    withoutValue: string[];
    lists: Option[];
    tags: Option[];
};

const props = defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: t('Contacts'), href: contacts(props.currentTeam.slug) },
            { title: t('Segments'), href: index(props.currentTeam.slug) },
            { title: props.segment?.name ?? t('New segment'), href: '#' },
        ],
    }),
});

const labels: Record<string, string> = {
    equals: t('is'),
    not_equals: t('is not'),
    contains: t('contains'),
    not_contains: t('does not contain'),
    starts_with: t('starts with'),
    empty: t('is empty'),
    not_empty: t('is not empty'),
    greater: t('is greater than'),
    less: t('is less than'),
    before: t('is before'),
    after: t('is after'),
    last_days: t('is in the last (days)'),
    older_days: t('is older than (days)'),
    yes: t('is yes'),
    no: t('is no'),
    in: t('is in'),
    not_in: t('is not in'),
};

const newCondition = (): SegmentCondition => ({
    field: 'email',
    operator: 'contains',
    value: '',
});

const form = useForm({
    name: props.segment?.name ?? '',
    match: props.segment?.rules.match ?? 'all',
    conditions: props.segment
        ? props.segment.rules.conditions.map((condition) => ({ ...condition }))
        : [newCondition()],
});

const typeOf = (condition: SegmentCondition) =>
    props.fields.find(({ key }) => key === condition.field)?.type ?? 'text';

const changeField = (condition: SegmentCondition) => {
    condition.operator = props.operators[typeOf(condition)][0];
    condition.value = '';
};

const optionsFor = (condition: SegmentCondition) =>
    ({ list: props.lists, tag: props.tags })[typeOf(condition)];

const inputType = (condition: SegmentCondition) =>
    condition.operator.endsWith('_days')
        ? 'number'
        : typeOf(condition) === 'date'
          ? 'date'
          : 'text';

const submit = () =>
    form.submit(
        props.segment
            ? update([props.currentTeam.slug, props.segment.id])
            : store(props.currentTeam.slug),
    );

const errorFor = (index: number) =>
    (form.errors as Record<string, string>)[`conditions.${index}.value`];

const counter = useHttp<
    { match: string; conditions: SegmentCondition[] },
    { total: number; mailable: number }
>({ match: 'all', conditions: [] });
const count = ref<{ total: number; mailable: number } | null>(null);

const showCount = () => {
    form.clearErrors();
    counter.match = form.match;
    counter.conditions = form.conditions;
    void counter.submit(preview(props.currentTeam.slug), {
        onSuccess: (result) => (count.value = result),
        onError: (errors) =>
            form.setError(errors as Parameters<typeof form.setError>[0]),
    });
};

watch(
    () => [form.match, form.conditions],
    () => (count.value = null),
    { deep: true },
);
</script>

<template>
    <ContactsPage :title="segment?.name ?? t('New segment')">
        <form class="max-w-3xl space-y-6" @submit.prevent="submit">
            <div class="grid max-w-xl gap-2">
                <Label for="name">{{ t('Name') }}</Label>
                <Input
                    id="name"
                    v-model="form.name"
                    maxlength="100"
                    :placeholder="t('For example: customers from Rosario')"
                    required
                />
                <InputError :message="form.errors.name" />
            </div>

            <div class="space-y-3">
                <div class="grid max-w-xl gap-2">
                    <Label for="match">{{ t('Include contacts that') }}</Label>
                    <select id="match" v-model="form.match" :class="fieldClass">
                        <option value="all">
                            {{ t('meet all the conditions') }}
                        </option>
                        <option value="any">
                            {{ t('meet at least one condition') }}
                        </option>
                    </select>
                </div>

                <div
                    v-for="(condition, position) in form.conditions"
                    :key="position"
                    class="space-y-2 rounded-lg border p-3"
                    data-test="condition"
                >
                    <div class="grid gap-2 sm:grid-cols-[1fr_1fr_1fr_auto]">
                        <select
                            v-model="condition.field"
                            :aria-label="t('Field')"
                            :class="fieldClass"
                            @change="changeField(condition)"
                        >
                            <option
                                v-for="field in fields"
                                :key="field.key"
                                :value="field.key"
                            >
                                {{ field.label }}
                            </option>
                        </select>
                        <select
                            v-model="condition.operator"
                            :aria-label="t('Condition')"
                            :class="fieldClass"
                        >
                            <option
                                v-for="operator in operators[typeOf(condition)]"
                                :key="operator"
                                :value="operator"
                            >
                                {{ labels[operator] }}
                            </option>
                        </select>
                        <span
                            v-if="withoutValue.includes(condition.operator)"
                        />
                        <select
                            v-else-if="optionsFor(condition)"
                            v-model="condition.value"
                            :aria-label="t('Value')"
                            :class="fieldClass"
                        >
                            <option value="">{{ t('Choose') }}</option>
                            <option
                                v-for="option in optionsFor(condition)"
                                :key="option.id"
                                :value="String(option.id)"
                            >
                                {{ option.name }}
                            </option>
                        </select>
                        <Input
                            v-else
                            :key="inputType(condition)"
                            :model-value="condition.value ?? ''"
                            :type="inputType(condition)"
                            :aria-label="t('Value')"
                            min="1"
                            maxlength="200"
                            @update:model-value="
                                condition.value = String($event)
                            "
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            :disabled="form.conditions.length === 1"
                            @click="form.conditions.splice(position, 1)"
                        >
                            {{ t('Remove') }}
                        </Button>
                    </div>
                    <InputError :message="errorFor(position)" />
                </div>

                <Button
                    type="button"
                    variant="outline"
                    :disabled="form.conditions.length >= 20"
                    @click="form.conditions.push(newCondition())"
                >
                    {{ t('Add condition') }}
                </Button>
                <InputError :message="form.errors.conditions" />
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <Button type="submit" :disabled="form.processing">
                    {{ t('Save') }}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="counter.processing"
                    @click="showCount"
                >
                    {{ t('Count contacts') }}
                </Button>
                <p v-if="count" class="text-sm" aria-live="polite">
                    {{
                        t(':total contacts, :mailable can receive emails', {
                            total: formatNumber(count.total),
                            mailable: formatNumber(count.mailable),
                        })
                    }}
                </p>
            </div>
        </form>
    </ContactsPage>
</template>
