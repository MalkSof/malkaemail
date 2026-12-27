<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { activity, edit, index } from '@/routes/teams';

type Props = {
    team: { name: string; slug: string };
    logs: {
        id: number;
        action: string;
        user: string | null;
        details: string | null;
        date: string;
    }[];
    previousPageUrl: string | null;
    nextPageUrl: string | null;
};

defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: t('Teams'), href: index() },
            { title: props.team.name, href: edit(props.team.slug) },
            { title: t('Activity log'), href: activity(props.team.slug) },
        ],
    }),
});

const formatDate = (date: string) =>
    new Date(date).toLocaleString(document.documentElement.lang);
</script>

<template>
    <Head :title="t('Activity log')" />

    <div class="space-y-6">
        <Heading
            variant="small"
            :title="t('Activity log')"
            :description="t('Changes made to this team and its members')"
        />

        <p v-if="logs.length === 0" class="text-sm text-muted-foreground">
            {{ t('No activity yet.') }}
        </p>

        <ul v-else class="divide-y rounded-lg border">
            <li
                v-for="log in logs"
                :key="log.id"
                data-test="activity-row"
                class="flex flex-wrap justify-between gap-2 p-4 text-sm"
            >
                <div>
                    <p class="font-medium">{{ log.action }}</p>
                    <p v-if="log.details" class="text-muted-foreground">
                        {{ log.details }}
                    </p>
                </div>
                <div class="text-right text-muted-foreground">
                    <p>{{ log.user ?? '—' }}</p>
                    <time :datetime="log.date">{{ formatDate(log.date) }}</time>
                </div>
            </li>
        </ul>

        <div class="flex gap-2">
            <Button v-if="previousPageUrl" variant="outline" as-child>
                <Link :href="previousPageUrl">{{ t('Newer') }}</Link>
            </Button>
            <Button v-if="nextPageUrl" variant="outline" as-child>
                <Link :href="nextPageUrl">{{ t('Older') }}</Link>
            </Button>
        </div>
    </div>
</template>
