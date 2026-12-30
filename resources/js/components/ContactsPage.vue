<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { t } from '@/lib/i18n';
import { index as contacts } from '@/routes/contacts';
import { index as groups } from '@/routes/contacts/groups';
import { index as imports } from '@/routes/contacts/imports';
import { index as segments } from '@/routes/contacts/segments';
import { index as suppressions } from '@/routes/contacts/suppressions';

defineProps<{ title: string; description?: string }>();

const page = usePage();
const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

const tabs = computed(() => {
    const team = page.props.currentTeam;

    if (!team) {
        return [];
    }

    const contactsUrl = contacts(team.slug).url;

    return [
        {
            title: t('Contacts'),
            href: contactsUrl,
            active: isCurrentUrl(contactsUrl),
        },
        { title: t('Lists, tags and fields'), href: groups(team.slug).url },
        { title: t('Segments'), href: segments(team.slug).url },
        ...(team.role === 'viewer'
            ? []
            : [{ title: t('Imports'), href: imports(team.slug).url }]),
        { title: t('Blocked addresses'), href: suppressions(team.slug).url },
    ].map((tab) => ({ active: isCurrentOrParentUrl(tab.href), ...tab }));
});
</script>

<template>
    <Head :title="title" />

    <div
        class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6 px-4 py-4 md:px-8"
    >
        <nav
            class="flex gap-1 overflow-x-auto overflow-y-hidden border-b"
            :aria-label="t('Contacts')"
        >
            <Link
                v-for="tab in tabs"
                :key="tab.href"
                :href="tab.href"
                :aria-current="tab.active ? 'page' : undefined"
                class="border-b-2 px-3 py-2 text-sm whitespace-nowrap"
                :class="
                    tab.active
                        ? 'border-primary font-semibold text-primary'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
            >
                {{ tab.title }}
            </Link>
        </nav>

        <header class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-2xl font-semibold tracking-tight break-words">
                    {{ title }}
                </h1>
                <p v-if="description" class="text-muted-foreground">
                    {{ description }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2"><slot name="actions" /></div>
        </header>

        <slot />
    </div>
</template>
