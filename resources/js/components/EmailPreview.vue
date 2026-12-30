<script setup lang="ts">
import { useHttp, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { t } from '@/lib/i18n';
import { preview, test } from '@/routes/email';

/** Buttons to see the email as it will arrive and to receive a test. */
const props = defineProps<{
    content: () => Promise<{
        mjml: string;
        subject?: string;
        preheader?: string;
    }>;
    onlyTest?: boolean;
}>();

type Preview = {
    html: string;
    text: string;
    clipped: boolean;
    unknown: string[];
};

const team = usePage().props.currentTeam!.slug;
const open = ref(false);
const view = ref<'desktop' | 'phone' | 'text'>('desktop');
const result = ref<Preview | null>(null);
const http = useHttp<
    { mjml: string; subject: string; preheader: string },
    Preview & { message: string }
>({ mjml: '', subject: '', preheader: '' });

const fill = async () =>
    Object.assign(http, { subject: '', preheader: '' }, await props.content());

const fail = (errors: Record<string, string>) =>
    toast.error(Object.values(errors)[0] ?? t('Something went wrong.'));

async function show() {
    await fill();
    void http.submit(preview(team), {
        onSuccess: (response) => {
            result.value = response;
            open.value = true;
        },
        onError: fail,
    });
}

async function send() {
    await fill();
    void http.submit(test(team), {
        onSuccess: (response) => toast.success(response.message),
        onError: fail,
    });
}
</script>

<template>
    <Button
        v-if="!onlyTest"
        type="button"
        variant="outline"
        data-test="preview"
        :disabled="http.processing"
        @click="show"
    >
        {{ t('Preview') }}
    </Button>
    <Button
        type="button"
        variant="outline"
        data-test="send-test"
        :disabled="http.processing"
        @click="send"
    >
        {{ t('Send me a test') }}
    </Button>

    <Dialog v-model:open="open">
        <DialogContent class="flex h-[90vh] flex-col sm:max-w-4xl">
            <DialogHeader>
                <DialogTitle>{{ t('Preview') }}</DialogTitle>
                <DialogDescription>
                    {{ t('With your data as an example.') }}
                </DialogDescription>
            </DialogHeader>
            <template v-if="result">
                <p v-if="result.clipped" class="text-sm text-warning">
                    {{ t('It is so long that Gmail will cut it. Shorten it.') }}
                </p>
                <p v-if="result.unknown.length" class="text-sm text-warning">
                    {{
                        t('These data do not exist and will be empty: :names', {
                            names: result.unknown.join(', '),
                        })
                    }}
                </p>
                <div class="flex gap-1">
                    <Button
                        v-for="item in [
                            { key: 'desktop' as const, label: t('Computer') },
                            { key: 'phone' as const, label: t('Phone') },
                            { key: 'text' as const, label: t('Only text') },
                        ]"
                        :key="item.key"
                        type="button"
                        size="sm"
                        :variant="view === item.key ? 'secondary' : 'ghost'"
                        @click="view = item.key"
                    >
                        {{ item.label }}
                    </Button>
                </div>
                <pre
                    v-if="view === 'text'"
                    class="flex-1 overflow-auto rounded border p-4 text-sm whitespace-pre-wrap"
                    >{{ result.text }}</pre>
                <!-- Without permissions: no scripts, forms or access to the page. -->
                <iframe
                    v-else
                    sandbox=""
                    :srcdoc="result.html"
                    :title="t('Preview')"
                    class="mx-auto min-h-0 w-full flex-1 rounded border bg-white"
                    :class="{ 'max-w-[375px]': view === 'phone' }"
                />
            </template>
        </DialogContent>
    </Dialog>
</template>
