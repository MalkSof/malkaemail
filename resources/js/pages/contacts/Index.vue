<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Search, Upload, Users } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import ConfirmButton from '@/components/ConfirmButton.vue';
import ContactsPage from '@/components/ContactsPage.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageLinks from '@/components/PageLinks.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { fieldClass, formatDate, formatNumber } from '@/lib/format';
import { t } from '@/lib/i18n';
import { bulk, create, exportMethod, index, show } from '@/routes/contacts';
import { index as imports } from '@/routes/contacts/imports';
import type { Option, Team } from '@/types';

type Filters = Partial<
    Record<'q' | 'list' | 'tag' | 'segment' | 'status', string | number>
>;

type Props = {
    currentTeam: Team;
    contacts: {
        id: number;
        email: string;
        name: string;
        tags: string[];
        blocked: string | null;
        date: string;
    }[];
    total: number;
    filters: Filters;
    lists: Option[];
    tags: Option[];
    segments: Option[];
    can: { manage: boolean; export: boolean };
    previousPageUrl: string | null;
    nextPageUrl: string | null;
};

const props = defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: t('Contacts'), href: index(props.currentTeam.slug) },
        ],
    }),
});

const filters = reactive({
    q: props.filters.q ?? '',
    list: props.filters.list ?? '',
    tag: props.filters.tag ?? '',
    segment: props.filters.segment ?? '',
    status: props.filters.status ?? '',
});

const query = computed(() =>
    Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value !== ''),
    ),
);
const filtered = computed(() => Object.keys(props.filters).length > 0);

const applyFilters = () =>
    router.get(index(props.currentTeam.slug).url, query.value, {
        preserveState: true,
        preserveScroll: true,
    });

const clearFilters = () => {
    Object.assign(filters, {
        q: '',
        list: '',
        tag: '',
        segment: '',
        status: '',
    });
    applyFilters();
};

const selected = ref<number[]>([]);
watch(
    () => props.contacts,
    () => (selected.value = []),
);

const allSelected = computed({
    get: () =>
        props.contacts.length > 0 &&
        selected.value.length === props.contacts.length,
    set: (value) =>
        (selected.value = value
            ? props.contacts.map((contact) => contact.id)
            : []),
});

// "action:id", so a single select offers every group.
const change = ref('');
const changes = computed(() => [
    { action: 'add_list', label: t('Add to list'), options: props.lists },
    {
        action: 'remove_list',
        label: t('Remove from list'),
        options: props.lists,
    },
    { action: 'add_tag', label: t('Add tag'), options: props.tags },
    { action: 'remove_tag', label: t('Remove tag'), options: props.tags },
]);

const applyChange = () => {
    const [action, target] = change.value.split(':');
    router.post(
        bulk(props.currentTeam.slug).url,
        { action, target, contacts: selected.value },
        { preserveScroll: true, onSuccess: () => (change.value = '') },
    );
};
</script>

<template>
    <ContactsPage
        :title="t('Contacts')"
        :description="
            filtered
                ? t(':count found', { count: formatNumber(total) })
                : t(':count in total', { count: formatNumber(total) })
        "
    >
        <template #actions>
            <Button v-if="can.export && total > 0" variant="outline" as-child>
                <a :href="exportMethod(currentTeam.slug, { query }).url">
                    {{ t('Export') }}
                </a>
            </Button>
            <template v-if="can.manage">
                <Button variant="outline" as-child>
                    <Link :href="imports(currentTeam.slug)">
                        <Upload />
                        {{ t('Import') }}
                    </Link>
                </Button>
                <Button as-child>
                    <Link :href="create(currentTeam.slug)">
                        {{ t('New contact') }}
                    </Link>
                </Button>
            </template>
        </template>

        <form
            v-if="total > 0 || filtered"
            class="grid grid-cols-2 gap-2 lg:grid-cols-[1.6fr_repeat(4,1fr)]"
            role="search"
            @submit.prevent="applyFilters"
        >
            <Input
                v-model="filters.q"
                type="search"
                maxlength="100"
                :aria-label="t('Search by email or name')"
                :placeholder="t('Search by email or name')"
                class="col-span-2 lg:col-span-1"
            />
            <select
                v-for="filter in [
                    {
                        key: 'list' as const,
                        label: t('All lists'),
                        options: lists,
                    },
                    {
                        key: 'tag' as const,
                        label: t('All tags'),
                        options: tags,
                    },
                    {
                        key: 'segment' as const,
                        label: t('All segments'),
                        options: segments,
                    },
                ]"
                :key="filter.key"
                v-model="filters[filter.key]"
                :aria-label="filter.label"
                :class="fieldClass"
                @change="applyFilters"
            >
                <option value="">{{ filter.label }}</option>
                <option
                    v-for="option in filter.options"
                    :key="option.id"
                    :value="option.id"
                >
                    {{ option.name }}
                </option>
            </select>
            <select
                v-model="filters.status"
                :aria-label="t('Any status')"
                :class="fieldClass"
                @change="applyFilters"
            >
                <option value="">{{ t('Any status') }}</option>
                <option value="active">{{ t('Active') }}</option>
                <option value="suppressed">
                    {{ t('Unsubscribed or blocked') }}
                </option>
            </select>
        </form>

        <EmptyState
            v-if="contacts.length === 0 && filtered"
            :icon="Search"
            :title="t('No contacts match these filters.')"
        >
            <Button variant="outline" @click="clearFilters">
                {{ t('Clear filters') }}
            </Button>
        </EmptyState>
        <EmptyState
            v-else-if="contacts.length === 0"
            :icon="Users"
            :title="t('Bring your contacts')"
            :description="t('Import a file from Excel, Brevo or Mailchimp.')"
        >
            <template v-if="can.manage">
                <Button as-child>
                    <Link :href="imports(currentTeam.slug)">
                        <Upload />
                        {{ t('Import contacts') }}
                    </Link>
                </Button>
                <Button variant="outline" as-child>
                    <Link :href="create(currentTeam.slug)">
                        {{ t('Add one by hand') }}
                    </Link>
                </Button>
            </template>
        </EmptyState>

        <div v-else class="overflow-x-auto rounded-xl border bg-card">
            <div
                v-if="selected.length > 0"
                class="flex flex-wrap items-center gap-2 border-b bg-secondary p-3 text-sm"
            >
                <span>
                    {{
                        t(':count selected', {
                            count: String(selected.length),
                        })
                    }}
                </span>
                <select
                    v-model="change"
                    :aria-label="t('Choose a change')"
                    :class="fieldClass"
                    class="max-w-60"
                >
                    <option value="">{{ t('Choose a change') }}</option>
                    <template v-for="group in changes" :key="group.action">
                        <optgroup
                            v-if="group.options.length > 0"
                            :label="group.label"
                        >
                            <option
                                v-for="option in group.options"
                                :key="option.id"
                                :value="`${group.action}:${option.id}`"
                            >
                                {{ group.label }}: {{ option.name }}
                            </option>
                        </optgroup>
                    </template>
                </select>
                <Button
                    variant="outline"
                    :disabled="change === ''"
                    @click="applyChange"
                >
                    {{ t('Apply') }}
                </Button>
                <ConfirmButton
                    :label="t('Delete')"
                    :title="
                        t('Delete :count contacts?', {
                            count: String(selected.length),
                        })
                    "
                    :description="
                        t(
                            'Their data is erased and cannot be recovered. Unsubscribed people stay blocked.',
                        )
                    "
                    :action="bulk(currentTeam.slug)"
                    :data="{ action: 'delete', contacts: selected }"
                />
            </div>
            <table class="w-full text-sm">
                <thead
                    class="hidden border-b bg-muted text-left text-muted-foreground md:table-header-group"
                >
                    <tr>
                        <th v-if="can.manage" class="w-8 p-3">
                            <input
                                v-model="allSelected"
                                type="checkbox"
                                :aria-label="t('Select all')"
                            />
                        </th>
                        <th class="p-3 font-medium">{{ t('Email') }}</th>
                        <th class="p-3 font-medium">{{ t('Name') }}</th>
                        <th class="p-3 font-medium">{{ t('Tags') }}</th>
                        <th class="p-3 font-medium">{{ t('Status') }}</th>
                        <th class="p-3 font-medium">{{ t('Added') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr
                        v-for="contact in contacts"
                        :key="contact.id"
                        data-test="contact-row"
                        class="grid grid-cols-[auto_1fr_auto] items-start hover:bg-muted/60 md:table-row"
                    >
                        <td v-if="can.manage" class="p-3">
                            <input
                                v-model="selected"
                                type="checkbox"
                                :value="contact.id"
                                :aria-label="contact.email"
                            />
                        </td>
                        <td class="min-w-0 p-3 pb-0 break-all md:pb-3">
                            <Link
                                :href="show([currentTeam.slug, contact.id])"
                                class="font-medium underline-offset-4 hover:underline"
                            >
                                {{ contact.email }}
                            </Link>
                        </td>
                        <td
                            class="col-start-2 row-start-2 px-3 pb-3 text-muted-foreground empty:hidden md:p-3 md:text-foreground"
                        >
                            {{ contact.name || '—' }}
                        </td>
                        <td class="hidden p-3 md:table-cell">
                            <span class="flex flex-wrap gap-1">
                                <Badge
                                    v-for="tag in contact.tags"
                                    :key="tag"
                                    variant="outline"
                                >
                                    {{ tag }}
                                </Badge>
                            </span>
                        </td>
                        <td class="p-3">
                            <Badge
                                class="border-transparent"
                                :class="
                                    contact.blocked
                                        ? 'bg-warning-soft text-warning'
                                        : 'bg-success-soft text-success'
                                "
                            >
                                {{ contact.blocked ?? t('Active') }}
                            </Badge>
                        </td>
                        <td
                            class="hidden p-3 whitespace-nowrap text-muted-foreground md:table-cell"
                        >
                            {{ formatDate(contact.date) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <PageLinks
            :previous-page-url="previousPageUrl"
            :next-page-url="nextPageUrl"
        />
    </ContactsPage>
</template>
