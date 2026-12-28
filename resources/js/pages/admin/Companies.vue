<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import PageLinks from '@/components/PageLinks.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { fieldClass, formatNumber, formatPercent } from '@/lib/format';
import { t } from '@/lib/i18n';
import { index, show } from '@/routes/admin/companies';
import { index as reports } from '@/routes/admin/reports';
import { index as requests } from '@/routes/admin/requests';
import type { CompanySummary, Paginated } from '@/types';

const props = defineProps<{
    companies: Paginated<CompanySummary>;
    filters: { search: string; status: CompanySummary['status'] | null };
    openReports: number;
    openRequests: number;
}>();

defineOptions({
    layout: () => ({
        breadcrumbs: [{ title: t('Administration'), href: index() }],
    }),
});

const search = ref(props.filters.search);
const status = ref(props.filters.status ?? '');

const filter = () =>
    router.visit(
        index({
            query: {
                search: search.value || undefined,
                status: status.value || undefined,
            },
        }),
        { preserveState: true },
    );
</script>

<template>
    <Head :title="t('Administration')" />

    <div class="w-full max-w-5xl space-y-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <Heading
                :title="t('Companies')"
                :description="t('Numbers of the last 30 days.')"
            />
            <div class="flex flex-wrap gap-2">
                <Button variant="outline" as-child>
                    <Link :href="requests()">
                        {{ t('Access requests') }} ({{
                            formatNumber(openRequests)
                        }})
                    </Link>
                </Button>
                <Button variant="outline" as-child>
                    <Link :href="reports()">
                        {{ t('Abuse reports') }} ({{
                            formatNumber(openReports)
                        }})
                    </Link>
                </Button>
            </div>
        </div>

        <form class="flex flex-wrap gap-2" @submit.prevent="filter">
            <Input
                v-model="search"
                type="search"
                class="w-full sm:w-72"
                :aria-label="t('Search')"
                :placeholder="t('Name, email of the owner or domain')"
            />
            <select
                v-model="status"
                :class="[fieldClass, 'w-auto']"
                :aria-label="t('Status')"
                @change="filter"
            >
                <option value="">{{ t('All') }}</option>
                <option value="pending">{{ t('Waiting for approval') }}</option>
                <option value="active">{{ t('Approved') }}</option>
                <option value="suspended">{{ t('Suspended') }}</option>
            </select>
            <Button type="submit" variant="outline">{{ t('Search') }}</Button>
        </form>

        <p
            v-if="companies.data.length === 0"
            class="text-sm text-muted-foreground"
        >
            {{ t('No results.') }}
        </p>
        <div v-else class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b text-left text-muted-foreground">
                        <th class="p-3 font-medium">{{ t('Company') }}</th>
                        <th class="p-3 font-medium">{{ t('Status') }}</th>
                        <th class="p-3 text-right font-medium">
                            {{ t('Sent emails') }}
                        </th>
                        <th class="p-3 text-right font-medium">
                            {{ t('Bounced') }}
                        </th>
                        <th class="p-3 text-right font-medium">
                            {{ t('Marked as spam') }}
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-for="company in companies.data" :key="company.slug">
                        <td class="p-3">
                            <Link
                                :href="show(company.slug)"
                                class="font-medium underline"
                            >
                                {{ company.name }}
                            </Link>
                            <span class="block text-muted-foreground">
                                {{ company.owners.join(', ') }}
                            </span>
                        </td>
                        <td class="p-3">
                            <Badge
                                :variant="
                                    company.status === 'active'
                                        ? 'secondary'
                                        : company.status === 'pending'
                                          ? 'default'
                                          : 'destructive'
                                "
                            >
                                {{ company.statusLabel }}
                            </Badge>
                        </td>
                        <td class="p-3 text-right tabular-nums">
                            {{ formatNumber(company.sent) }}
                        </td>
                        <td
                            class="p-3 text-right tabular-nums"
                            :class="{
                                'font-semibold text-red-600': company.atRisk,
                            }"
                        >
                            {{ formatPercent(company.bounced, company.sent) }}
                        </td>
                        <td class="p-3 text-right tabular-nums">
                            {{ formatNumber(company.complained) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <PageLinks
            :previous-page-url="companies.prev_page_url"
            :next-page-url="companies.next_page_url"
        />
    </div>
</template>
