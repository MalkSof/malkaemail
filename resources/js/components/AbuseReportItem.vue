<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import { show } from '@/routes/admin/companies';
import { update } from '@/routes/admin/reports';
import type { AbuseReport } from '@/types';

defineProps<{ report: AbuseReport }>();
</script>

<template>
    <li class="flex flex-wrap justify-between gap-3 p-4 text-sm">
        <div class="min-w-0 flex-1 space-y-1">
            <p class="text-muted-foreground">
                <Link
                    v-if="report.company && !report.company.deleted_at"
                    :href="show(report.company.slug)"
                    class="font-medium text-foreground underline"
                >
                    {{ report.company.name }}
                </Link>
                <span v-else class="font-medium text-foreground">
                    {{ report.company?.name ?? t('Unknown company') }}
                </span>
                · {{ formatDateTime(report.date) }}
                <template v-if="report.email"> · {{ report.email }}</template>
            </p>
            <p class="break-words whitespace-pre-line">{{ report.message }}</p>
        </div>
        <Button variant="outline" size="sm" as-child>
            <Link as="button" :href="update(report.id)" preserve-scroll>
                {{ report.resolved ? t('Open again') : t('Mark as resolved') }}
            </Link>
        </Button>
    </li>
</template>
