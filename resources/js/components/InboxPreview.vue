<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { t } from '@/lib/i18n';
import type { EmailVariables } from '@/types';

/** How the email is seen in the inbox, before it is opened. */
const props = defineProps<{
    from: string;
    subject: string;
    preheader: string;
    variables: EmailVariables;
}>();

const [firstName, ...lastNames] = usePage().props.auth.user.name.split(' ');

// Same example as the preview: whoever is writing.
const example = (text: string) =>
    text.replace(
        /{{\s*(\w+)\s*(?:\|([^}]*))?}}/g,
        (_, key: string, fallback?: string) =>
            ({ first_name: firstName, last_name: lastNames.join(' ') })[key] ||
            fallback ||
            props.variables[key] ||
            '',
    );

const sender = computed(() => props.from || t('Sender name'));
</script>

<template>
    <figure class="space-y-2">
        <figcaption class="text-sm font-medium">
            {{ t('This is how it is seen in the inbox') }}
        </figcaption>
        <div class="overflow-hidden rounded-xl border bg-card shadow-sm">
            <div class="flex gap-3 p-4">
                <span
                    class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary font-semibold text-primary-foreground uppercase"
                    aria-hidden="true"
                >
                    {{ sender.charAt(0) }}
                </span>
                <div class="min-w-0 flex-1 text-sm">
                    <p class="flex justify-between gap-2">
                        <span class="truncate font-semibold">{{ sender }}</span>
                        <span class="text-xs text-muted-foreground">
                            {{ t('now') }}
                        </span>
                    </p>
                    <p
                        class="truncate"
                        :class="
                            subject ? 'font-medium' : 'text-muted-foreground'
                        "
                    >
                        {{ subject ? example(subject) : t('No subject') }}
                    </p>
                    <p class="truncate text-muted-foreground">
                        {{ example(preheader) }}
                    </p>
                </div>
            </div>
            <div class="space-y-3 border-t p-4 opacity-40" aria-hidden="true">
                <div v-for="row in 2" :key="row" class="flex gap-3">
                    <span class="size-10 shrink-0 rounded-full bg-secondary" />
                    <span class="flex-1 space-y-2 pt-1">
                        <span class="block h-2.5 w-1/3 rounded bg-secondary" />
                        <span class="block h-2.5 w-3/4 rounded bg-secondary" />
                    </span>
                </div>
            </div>
        </div>
    </figure>
</template>
