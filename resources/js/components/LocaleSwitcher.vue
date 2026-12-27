<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { t } from '@/lib/i18n';
import { update } from '@/routes/locale';

const page = usePage();

const change = (event: Event) => {
    router.visit(update(), {
        data: { locale: (event.target as HTMLSelectElement).value },
        preserveScroll: true,
    });
};
</script>

<template>
    <select
        :value="page.props.locale"
        :aria-label="t('Language')"
        data-test="locale-switcher"
        class="h-9 rounded-md border bg-background px-3 text-sm"
        @change="change"
    >
        <option
            v-for="(name, code) in page.props.locales"
            :key="code"
            :value="code"
        >
            {{ name }}
        </option>
    </select>
</template>
