<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AbuseReportItem from '@/components/AbuseReportItem.vue';
import Heading from '@/components/Heading.vue';
import PageLinks from '@/components/PageLinks.vue';
import { t } from '@/lib/i18n';
import { index as companies } from '@/routes/admin/companies';
import { index } from '@/routes/admin/reports';
import type { AbuseReport, Paginated } from '@/types';

defineProps<{ reports: Paginated<AbuseReport> }>();

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: t('Administration'), href: companies() },
            { title: t('Abuse reports'), href: index() },
        ],
    }),
});
</script>

<template>
    <Head :title="t('Abuse reports')" />

    <div class="w-full max-w-5xl space-y-6 p-4">
        <Heading
            :title="t('Abuse reports')"
            :description="
                t('What people say about the emails sent from this server.')
            "
        />
        <p
            v-if="reports.data.length === 0"
            class="text-sm text-muted-foreground"
        >
            {{ t('There are no reports.') }}
        </p>
        <ul v-else class="divide-y rounded-lg border">
            <AbuseReportItem
                v-for="report in reports.data"
                :key="report.id"
                :report="report"
            />
        </ul>
        <PageLinks
            :previous-page-url="reports.prev_page_url"
            :next-page-url="reports.next_page_url"
        />
    </div>
</template>
