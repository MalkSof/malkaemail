<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { FileSpreadsheet, Upload } from '@lucide/vue';
import { ref } from 'vue';
import ContactsPage from '@/components/ContactsPage.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatDate, formatNumber } from '@/lib/format';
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

const dragging = ref(false);

// The next page shows the data before anything is imported.
function upload(files?: FileList | null) {
    dragging.value = false;
    form.file = files?.[0] ?? null;

    if (form.file) {
        form.submit(store(props.currentTeam.slug));
    }
}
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
        <div class="space-y-3">
            <label
                class="flex cursor-pointer flex-col items-center gap-3 rounded-xl border-2 border-dashed px-6 py-14 text-center transition-colors hover:border-primary hover:bg-muted has-focus-visible:border-primary has-focus-visible:ring-4 has-focus-visible:ring-ring/30"
                :class="
                    dragging ? 'border-primary bg-secondary' : 'border-input'
                "
                @dragover.prevent="dragging = true"
                @dragleave="dragging = false"
                @drop.prevent="upload($event.dataTransfer?.files)"
            >
                <span
                    class="flex size-14 items-center justify-center rounded-full bg-secondary text-primary"
                >
                    <Spinner v-if="form.processing" class="size-6" />
                    <Upload v-else class="size-6" aria-hidden="true" />
                </span>
                <span class="space-y-1">
                    <span class="block text-lg font-semibold">
                        {{
                            form.processing
                                ? t('Uploading :name', {
                                      name: form.file?.name ?? '',
                                  })
                                : t('Drop your CSV file here')
                        }}
                    </span>
                    <span class="block text-sm text-muted-foreground">
                        {{ t('or click to choose it from your computer') }}
                    </span>
                </span>
                <input
                    id="file"
                    type="file"
                    accept=".csv,.txt,text/csv"
                    class="sr-only"
                    :disabled="form.processing"
                    @change="upload(($event.target as HTMLInputElement).files)"
                />
            </label>
            <InputError :message="form.errors.file" />
            <p class="flex items-center gap-2 text-sm text-muted-foreground">
                <FileSpreadsheet class="size-4 shrink-0" aria-hidden="true" />
                {{
                    t(
                        'From Excel or Google Sheets: save or download the sheet as CSV.',
                    )
                }}
            </p>
        </div>

        <section v-if="imports.length > 0" class="space-y-3">
            <h2 class="text-lg font-semibold">{{ t('Previous imports') }}</h2>
            <ul class="divide-y rounded-xl border bg-card text-sm">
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
