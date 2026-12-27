<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ConfirmButton from '@/components/ConfirmButton.vue';
import ContactsPage from '@/components/ContactsPage.vue';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { index as contacts } from '@/routes/contacts';
import { create, destroy, edit, index } from '@/routes/contacts/segments';
import type { Team } from '@/types';

type Props = {
    currentTeam: Team;
    segments: { id: number; name: string; conditions: number }[];
    canManage: boolean;
};

defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: t('Contacts'), href: contacts(props.currentTeam.slug) },
            { title: t('Segments'), href: index(props.currentTeam.slug) },
        ],
    }),
});
</script>

<template>
    <ContactsPage
        :title="t('Segments')"
        :description="
            t('Saved filters that update themselves as your contacts change.')
        "
    >
        <template v-if="canManage" #actions>
            <Button as-child>
                <Link :href="create(currentTeam.slug)">
                    {{ t('New segment') }}
                </Link>
            </Button>
        </template>

        <p v-if="segments.length === 0" class="text-sm text-muted-foreground">
            {{ t('No segments yet.') }}
        </p>
        <ul v-else class="divide-y rounded-lg border text-sm">
            <li
                v-for="segment in segments"
                :key="segment.id"
                class="flex flex-wrap items-center justify-between gap-2 p-3"
            >
                <div>
                    <p class="font-medium">{{ segment.name }}</p>
                    <p class="text-muted-foreground">
                        {{
                            t('Conditions: :count', {
                                count: String(segment.conditions),
                            })
                        }}
                    </p>
                </div>
                <div class="flex">
                    <Button variant="ghost" size="sm" as-child>
                        <Link
                            :href="
                                contacts(currentTeam.slug, {
                                    query: { segment: segment.id },
                                })
                            "
                        >
                            {{ t('See contacts') }}
                        </Link>
                    </Button>
                    <template v-if="canManage">
                        <Button variant="ghost" size="sm" as-child>
                            <Link :href="edit([currentTeam.slug, segment.id])">
                                {{ t('Edit') }}
                            </Link>
                        </Button>
                        <ConfirmButton
                            size="sm"
                            :label="t('Delete')"
                            :title="t('Delete :name?', { name: segment.name })"
                            :description="t('The contacts are kept.')"
                            :action="destroy([currentTeam.slug, segment.id])"
                        />
                    </template>
                </div>
            </li>
        </ul>
    </ContactsPage>
</template>
