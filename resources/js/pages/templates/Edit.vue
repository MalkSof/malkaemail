<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import {
    defineAsyncComponent,
    onBeforeUnmount,
    ref,
    useTemplateRef,
} from 'vue';
import EmailPreview from '@/components/EmailPreview.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { t } from '@/lib/i18n';
import { index, update } from '@/routes/templates';
import type { EmailVariables, Team } from '@/types';

// It is heavy, so it is only downloaded here.
const EmailEditor = defineAsyncComponent(
    () => import('@/components/EmailEditor.vue'),
);

type Props = {
    currentTeam: Team;
    template: { id: number; name: string; mjml: string };
    variables: EmailVariables;
};

const props = defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: t('Templates'), href: index(props.currentTeam.slug) },
            { title: props.template.name, href: '#' },
        ],
    }),
});

const editor = useTemplateRef<{ getMjml: () => Promise<string> }>('editor');
const unsaved = useUnsavedChanges();
const form = useForm({ name: props.template.name, mjml: '' });
const mjml = async () => (await editor.value?.getMjml()) ?? props.template.mjml;

async function save() {
    form.mjml = await mjml();
    form.submit(update([props.currentTeam.slug, props.template.id]), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => (unsaved.value = false),
    });
}
</script>

<template>
    <Head :title="template.name" />

    <div class="flex h-[calc(100svh-5rem)] min-h-[32rem] flex-col gap-3 p-4">
        <form class="flex flex-wrap items-center gap-2" @submit.prevent="save">
            <Input
                v-model="form.name"
                :aria-label="t('Name')"
                maxlength="100"
                class="max-w-sm flex-1"
                required
                @input="unsaved = true"
            />
            <span class="flex-1 text-right text-sm text-muted-foreground">
                {{ unsaved ? t('Unsaved changes') : '' }}
            </span>
            <EmailPreview :content="async () => ({ mjml: await mjml() })" />
            <Button type="submit" data-test="save" :disabled="form.processing">
                {{ t('Save') }}
            </Button>
        </form>
        <InputError :message="form.errors.name ?? form.errors.mjml" />
        <EmailEditor
            ref="editor"
            :mjml="template.mjml"
            :variables="variables"
            @change="unsaved = true"
        />
    </div>
</template>
