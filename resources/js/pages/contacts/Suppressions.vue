<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmButton from '@/components/ConfirmButton.vue';
import ContactsPage from '@/components/ContactsPage.vue';
import InputError from '@/components/InputError.vue';
import PageLinks from '@/components/PageLinks.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { fieldClass, formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import { index } from '@/routes/contacts';
import * as suppressionRoutes from '@/routes/contacts/suppressions';
import type { Team } from '@/types';

type Props = {
    currentTeam: Team;
    suppressions: {
        id: number;
        email: string | null;
        reason: string;
        removable: boolean;
        date: string;
    }[];
    search: string;
    canManage: boolean;
    previousPageUrl: string | null;
    nextPageUrl: string | null;
};

const props = defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: t('Contacts'), href: index(props.currentTeam.slug) },
            {
                title: t('Blocked addresses'),
                href: suppressionRoutes.index(props.currentTeam.slug),
            },
        ],
    }),
});

const q = ref(props.search);
const form = useForm({ emails: '' });

const search = () =>
    router.get(
        suppressionRoutes.index(props.currentTeam.slug).url,
        q.value ? { q: q.value } : {},
        { preserveState: true },
    );

const block = () =>
    form.submit(suppressionRoutes.store(props.currentTeam.slug), {
        onSuccess: () => form.reset(),
    });
</script>

<template>
    <ContactsPage
        :title="t('Blocked addresses')"
        :description="
            t('They never receive campaigns, even if you import them again.')
        "
    >
        <form
            v-if="canManage"
            class="max-w-xl space-y-2"
            @submit.prevent="block"
        >
            <Label for="emails">{{ t('Block addresses') }}</Label>
            <textarea
                id="emails"
                v-model="form.emails"
                rows="3"
                :class="fieldClass"
                :placeholder="t('One per line or separated by commas')"
                required
            />
            <p class="text-sm text-muted-foreground">
                {{
                    t(
                        'If you come from another platform, paste here the people who unsubscribed there.',
                    )
                }}
            </p>
            <InputError :message="form.errors.emails" />
            <Button type="submit" :disabled="form.processing">
                {{ t('Block') }}
            </Button>
        </form>

        <form
            class="flex max-w-xl gap-2"
            role="search"
            @submit.prevent="search"
        >
            <Input
                v-model="q"
                type="search"
                :placeholder="t('Search by email')"
                :aria-label="t('Search by email')"
            />
            <Button type="submit" variant="outline">{{ t('Search') }}</Button>
        </form>

        <p
            v-if="suppressions.length === 0"
            class="text-sm text-muted-foreground"
        >
            {{ props.search ? t('No results.') : t('No blocked addresses.') }}
        </p>
        <ul v-else class="divide-y rounded-lg border text-sm">
            <li
                v-for="item in suppressions"
                :key="item.id"
                class="flex items-center justify-between gap-3 p-3"
                data-test="suppression-row"
            >
                <div class="min-w-0">
                    <p class="font-medium break-all">
                        {{ item.email ?? t('Address of a deleted contact') }}
                    </p>
                    <p class="text-muted-foreground">
                        {{ item.reason }} · {{ formatDate(item.date) }}
                    </p>
                </div>
                <ConfirmButton
                    v-if="canManage && item.removable"
                    size="sm"
                    :label="t('Unblock')"
                    :title="t('Unblock this address?')"
                    :description="t('It will be able to receive campaigns.')"
                    :action="
                        suppressionRoutes.destroy([currentTeam.slug, item.id])
                    "
                />
            </li>
        </ul>

        <PageLinks
            :previous-page-url="previousPageUrl"
            :next-page-url="nextPageUrl"
        />
    </ContactsPage>
</template>
