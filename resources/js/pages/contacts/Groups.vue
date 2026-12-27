<script setup lang="ts">
import { computed } from 'vue';
import ContactsPage from '@/components/ContactsPage.vue';
import EditableList from '@/components/EditableList.vue';
import { formatNumber } from '@/lib/format';
import { t } from '@/lib/i18n';
import { index } from '@/routes/contacts';
import * as fields from '@/routes/contacts/fields';
import * as groups from '@/routes/contacts/groups';
import type { Team } from '@/types';

type Group = { id: number; name: string; count: number };

type Props = {
    currentTeam: Team;
    lists: Group[];
    tags: Group[];
    customFields: {
        id: number;
        name: string;
        key: string;
        typeLabel: string;
    }[];
    fieldTypes: { value: string; label: string }[];
    canManage: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: t('Contacts'), href: index(props.currentTeam.slug) },
            {
                title: t('Lists, tags and fields'),
                href: groups.index(props.currentTeam.slug),
            },
        ],
    }),
});

const team = computed(() => props.currentTeam.slug);

const withCount = (items: Group[]) =>
    items.map(({ id, name, count }) => ({
        id,
        name,
        detail: t(':count contacts', { count: formatNumber(count) }),
    }));
</script>

<template>
    <ContactsPage :title="t('Lists, tags and fields')">
        <EditableList
            v-for="group in [
                {
                    kind: 'lists',
                    title: t('Lists'),
                    description: t(
                        'Who you write to. For example: Newsletter, Wholesale.',
                    ),
                    placeholder: t('New list'),
                    items: withCount(lists),
                },
                {
                    kind: 'tags',
                    title: t('Tags'),
                    description: t(
                        'Short labels to describe contacts. For example: VIP.',
                    ),
                    placeholder: t('New tag'),
                    items: withCount(tags),
                },
            ]"
            :key="group.kind"
            :title="group.title"
            :description="group.description"
            :placeholder="group.placeholder"
            :items="group.items"
            :can-manage="canManage"
            :delete-warning="t('The contacts are kept.')"
            :store="groups.store([team, group.kind])"
            :update="(id) => groups.update([team, group.kind, id])"
            :destroy="(id) => groups.destroy([team, group.kind, id])"
        />

        <EditableList
            :title="t('Custom fields')"
            :description="
                t('Extra data for each contact. For example: City, Birthday.')
            "
            :placeholder="t('New field')"
            :items="
                customFields.map(({ id, name, key, typeLabel }) => ({
                    id,
                    name,
                    detail: `${typeLabel} · ${key}`,
                }))
            "
            :types="fieldTypes"
            :can-manage="canManage"
            :delete-warning="
                t(
                    'Its data is erased from every contact and cannot be recovered.',
                )
            "
            :store="fields.store(team)"
            :update="(id) => fields.update([team, id])"
            :destroy="(id) => fields.destroy([team, id])"
        />
    </ContactsPage>
</template>
