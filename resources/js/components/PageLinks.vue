<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';

defineProps<{
    previousPageUrl: string | null;
    nextPageUrl: string | null;
}>();
</script>

<template>
    <div v-if="previousPageUrl || nextPageUrl" class="flex gap-2">
        <Button v-if="previousPageUrl" variant="outline" as-child>
            <Link :href="previousPageUrl">{{ t('Previous') }}</Link>
        </Button>
        <Button v-if="nextPageUrl" variant="outline" as-child>
            <Link :href="nextPageUrl">{{ t('Next') }}</Link>
        </Button>
    </div>
</template>
