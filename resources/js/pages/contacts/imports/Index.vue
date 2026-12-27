<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import ContactsPage from '@/components/ContactsPage.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { fieldClass, formatDate, formatNumber } from '@/lib/format';
import { t } from '@/lib/i18n';
import { index as contacts } from '@/routes/contacts';
import { index, show, store } from '@/routes/contacts/imports';
import type { Team } from '@/types';

type Props = {
    currentTeam: Team;
    imports: {
        id: number;
        name: string;
        status: string;
        rows: number;
        date: string;
    }[];
};

const props = defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: t('Contacts'), href: contacts(props.currentTeam.slug) },
            { title: t('Imports'), href: index(props.currentTeam.slug) },
        ],
    }),
});

const form = useForm<{ file: File | null }>({ file: null });

const choose = (event: Event) =>
    (form.file = (event.target as HTMLInputElement).files?.[0] ?? null);
</script>

<template>
    <ContactsPage
        :title="t('Import contacts')"
        :description="
            t(
                'Upload a CSV file of up to 20 MB. You will see its data before importing.',
            )
        "
    >
        <form
            class="max-w-xl space-y-3 rounded-lg border p-4"
            @submit.prevent="form.submit(store(props.currentTeam.slug))"
        >
            <Label for="file">{{ t('CSV file') }}</Label>
            <input
                id="file"
                type="file"
                accept=".csv,.txt,text/csv"
                :class="fieldClass"
                required
                @change="choose"
            />
            <p class="text-sm text-muted-foreground">
                {{
                    t(
                        'From Excel or Google Sheets: save or download the sheet as CSV.',
                    )
                }}
            </p>
            <InputError :message="form.errors.file" />
            <Button type="submit" :disabled="!form.file || form.processing">
                {{ t('Continue') }}
            </Button>
        </form>

        <section v-if="imports.length > 0" class="space-y-3">
            <h2 class="font-medium">{{ t('Previous imports') }}</h2>
            <ul class="divide-y rounded-lg border text-sm">
                <li
                    v-for="item in imports"
                    :key="item.id"
                    class="flex items-center justify-between gap-3 p-3"
                >
                    <div class="min-w-0">
                        <Link
                            :href="show([currentTeam.slug, item.id])"
                            class="font-medium break-all underline-offset-4 hover:underline"
                        >
                            {{ item.name }}
                        </Link>
                        <p class="text-muted-foreground">
                            {{
                                t(':count rows', {
                                    count: formatNumber(item.rows),
                                })
                            }}
                            · {{ formatDate(item.date) }}
                        </p>
                    </div>
                    <Badge variant="secondary">{{ item.status }}</Badge>
                </li>
            </ul>
        </section>
    </ContactsPage>
</template>
