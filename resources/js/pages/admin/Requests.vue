<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import PageLinks from '@/components/PageLinks.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import { index as companies } from '@/routes/admin/companies';
import { destroy, index, update } from '@/routes/admin/requests';
import type { AccessRequest, Paginated } from '@/types';

defineProps<{ requests: Paginated<AccessRequest> }>();

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: t('Administration'), href: companies() },
            { title: t('Access requests'), href: index() },
        ],
    }),
});
</script>

<template>
    <Head :title="t('Access requests')" />

    <div class="w-full max-w-5xl space-y-6 p-4">
        <Heading
            :title="t('Access requests')"
            :description="
                t(
                    'Companies that want an account. When you invite one, it gets an email with a link.',
                )
            "
        />
        <p
            v-if="requests.data.length === 0"
            class="text-sm text-muted-foreground"
        >
            {{ t('There are no requests.') }}
        </p>
        <ul v-else class="divide-y rounded-lg border">
            <li
                v-for="request in requests.data"
                :key="request.id"
                class="flex flex-wrap justify-between gap-3 p-4 text-sm"
            >
                <div class="min-w-0 flex-1 space-y-1">
                    <p class="text-muted-foreground">
                        <span class="font-medium text-foreground">
                            {{ request.company }}
                        </span>
                        · {{ request.email }} ·
                        {{ formatDateTime(request.date) }}
                    </p>
                    <p
                        v-if="request.message"
                        class="break-words whitespace-pre-line"
                    >
                        {{ request.message }}
                    </p>
                    <p v-if="request.invitedAt" class="text-muted-foreground">
                        {{
                            t('Invited on :date', {
                                date: formatDateTime(request.invitedAt),
                            })
                        }}
                    </p>
                </div>
                <div class="flex gap-2">
                    <Button variant="ghost" size="sm" as-child>
                        <Link
                            as="button"
                            :href="destroy(request.id)"
                            preserve-scroll
                        >
                            {{ t('Delete') }}
                        </Link>
                    </Button>
                    <Button
                        :variant="request.invitedAt ? 'outline' : 'default'"
                        size="sm"
                        as-child
                    >
                        <Link
                            as="button"
                            :href="update(request.id)"
                            preserve-scroll
                        >
                            {{
                                request.invitedAt
                                    ? t('Invite again')
                                    : t('Invite')
                            }}
                        </Link>
                    </Button>
                </div>
            </li>
        </ul>
        <PageLinks
            :previous-page-url="requests.prev_page_url"
            :next-page-url="requests.next_page_url"
        />
    </div>
</template>
