<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import ConfirmButton from '@/components/ConfirmButton.vue';
import ContactsPage from '@/components/ContactsPage.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { fieldClass, formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import { destroy, index, store, unsubscribe, update } from '@/routes/contacts';
import type { CustomField, Option, Team } from '@/types';

type Props = {
    currentTeam: Team;
    contact: {
        id: number;
        email: string;
        firstName: string | null;
        lastName: string | null;
        fields: Record<string, string | number | boolean>;
        lists: number[];
        tags: number[];
        blocked: string | null;
        unsubscribed: boolean;
        consents: {
            id: number;
            granted: boolean;
            evidence: string | null;
            date: string;
        }[];
    } | null;
    customFields: CustomField[];
    lists: Option[];
    tags: Option[];
    canManage: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: t('Contacts'), href: index(props.currentTeam.slug) },
            { title: props.contact?.email ?? t('New contact'), href: '#' },
        ],
    }),
});

const form = useForm({
    email: '',
    consent: false,
    consent_evidence: '',
    first_name: props.contact?.firstName ?? '',
    last_name: props.contact?.lastName ?? '',
    fields: Object.fromEntries(
        props.customFields.map(({ key }) => [
            key,
            String(props.contact?.fields[key] ?? ''),
        ]),
    ) as Record<string, string>,
    lists: props.contact?.lists ?? [],
    tags: props.contact?.tags ?? [],
});

const submit = () =>
    props.contact
        ? form.submit(update([props.currentTeam.slug, props.contact.id]))
        : form.submit(store(props.currentTeam.slug));

const fieldError = (key: string) =>
    (form.errors as Record<string, string>)[`fields.${key}`];
</script>

<template>
    <ContactsPage :title="contact?.email ?? t('New contact')">
        <template v-if="contact" #actions>
            <Badge
                class="self-center"
                :variant="contact.blocked ? 'secondary' : 'default'"
            >
                {{ contact.blocked ?? t('Active') }}
            </Badge>
            <template v-if="canManage">
                <ConfirmButton
                    v-if="!contact.unsubscribed"
                    variant="outline"
                    :label="t('Unsubscribe')"
                    :title="t('Unsubscribe :email?', { email: contact.email })"
                    :description="
                        t(
                            'Use it when the person asks for it. You will not be able to undo it.',
                        )
                    "
                    :action="unsubscribe([currentTeam.slug, contact.id])"
                />
                <ConfirmButton
                    :label="t('Delete')"
                    :title="t('Delete :email?', { email: contact.email })"
                    :description="
                        t(
                            'Their data is erased and cannot be recovered. Unsubscribed people stay blocked.',
                        )
                    "
                    :action="destroy([currentTeam.slug, contact.id])"
                />
            </template>
        </template>

        <form class="max-w-xl space-y-6" @submit.prevent="submit">
            <fieldset :disabled="!canManage" class="space-y-4">
                <div v-if="!contact" class="grid gap-2">
                    <Label for="email">{{ t('Email') }}</Label>
                    <Input
                        id="email"
                        v-model="form.email"
                        type="email"
                        required
                    />
                    <p class="text-sm text-muted-foreground">
                        {{ t('It cannot be changed later.') }}
                    </p>
                    <InputError :message="form.errors.email" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="first_name">{{ t('First name') }}</Label>
                        <Input
                            id="first_name"
                            v-model="form.first_name"
                            maxlength="100"
                        />
                        <InputError :message="form.errors.first_name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="last_name">{{ t('Last name') }}</Label>
                        <Input
                            id="last_name"
                            v-model="form.last_name"
                            maxlength="100"
                        />
                        <InputError :message="form.errors.last_name" />
                    </div>
                </div>

                <div
                    v-for="field in customFields"
                    :key="field.key"
                    class="grid gap-2"
                >
                    <Label :for="`field-${field.key}`">{{ field.name }}</Label>
                    <select
                        v-if="field.type === 'boolean'"
                        :id="`field-${field.key}`"
                        v-model="form.fields[field.key]"
                        :class="fieldClass"
                    >
                        <option value="">—</option>
                        <option value="true">{{ t('Yes') }}</option>
                        <option value="false">{{ t('No') }}</option>
                    </select>
                    <Input
                        v-else
                        :id="`field-${field.key}`"
                        v-model="form.fields[field.key]"
                        :type="field.type === 'date' ? 'date' : 'text'"
                        :inputmode="
                            field.type === 'number' ? 'decimal' : undefined
                        "
                        maxlength="500"
                    />
                    <InputError :message="fieldError(field.key)" />
                </div>

                <template
                    v-for="group in [
                        {
                            key: 'lists' as const,
                            title: t('Lists'),
                            options: lists,
                        },
                        {
                            key: 'tags' as const,
                            title: t('Tags'),
                            options: tags,
                        },
                    ]"
                    :key="group.key"
                >
                    <fieldset v-if="group.options.length > 0" class="space-y-2">
                        <legend class="text-sm font-medium">
                            {{ group.title }}
                        </legend>
                        <div
                            class="flex max-h-40 flex-wrap gap-x-4 gap-y-2 overflow-y-auto"
                        >
                            <label
                                v-for="option in group.options"
                                :key="option.id"
                                class="flex items-center gap-2 text-sm"
                            >
                                <input
                                    v-model="form[group.key]"
                                    type="checkbox"
                                    :value="option.id"
                                />
                                {{ option.name }}
                            </label>
                        </div>
                    </fieldset>
                </template>

                <template v-if="!contact">
                    <div class="grid gap-2">
                        <Label for="consent_evidence">
                            {{ t('How did they agree to receive emails?') }}
                        </Label>
                        <Input
                            id="consent_evidence"
                            v-model="form.consent_evidence"
                            maxlength="500"
                            :placeholder="
                                t('For example: signed up in the store')
                            "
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
                                'This person gave permission to receive our emails.',
                            )
                        }}
                    </label>
                    <InputError :message="form.errors.consent" />
                </template>
            </fieldset>

            <Button v-if="canManage" type="submit" :disabled="form.processing">
                {{ t('Save') }}
            </Button>
        </form>

        <section v-if="contact" class="max-w-xl space-y-3">
            <h2 class="font-medium">{{ t('Consent history') }}</h2>
            <ul class="divide-y rounded-lg border text-sm">
                <li
                    v-for="consent in contact.consents"
                    :key="consent.id"
                    class="flex justify-between gap-3 p-3"
                >
                    <div class="min-w-0">
                        <p class="font-medium">
                            {{
                                consent.granted
                                    ? t('Permission given')
                                    : t('Permission withdrawn')
                            }}
                        </p>
                        <p class="break-words text-muted-foreground">
                            {{ consent.evidence }}
                        </p>
                    </div>
                    <time
                        :datetime="consent.date"
                        class="shrink-0 text-muted-foreground"
                    >
                        {{ formatDate(consent.date) }}
                    </time>
                </li>
            </ul>
        </section>
    </ContactsPage>
</template>
