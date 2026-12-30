<script setup lang="ts">
import { useHttp, usePage } from '@inertiajs/vue3';
import { useElementSize, useIntersectionObserver } from '@vueuse/core';
import { computed, ref, useTemplateRef } from 'vue';
import { show } from '@/routes/designs';

/** A design as it will arrive, in small. It is requested when it is seen. */
const props = defineProps<{ design: string | number }>();

const EMAIL_WIDTH = 640;

const team = usePage().props.currentTeam!.slug;
const frame = useTemplateRef<HTMLElement>('frame');
const { width } = useElementSize(frame);
const scale = computed(() => width.value / EMAIL_WIDTH);
const html = ref('');
const http = useHttp<Record<string, never>, { html: string }>({});

const { stop } = useIntersectionObserver(frame, ([entry]) => {
    if (entry?.isIntersecting) {
        stop();
        void http
            .submit(show([team, props.design]), {
                onSuccess: (result) => (html.value = result.html),
            })
            // Without the picture the name is still there to choose.
            .catch(() => undefined);
    }
});
</script>

<template>
    <div
        ref="frame"
        class="relative aspect-4/3 overflow-hidden bg-secondary"
        aria-hidden="true"
    >
        <iframe
            v-if="html && scale"
            sandbox=""
            tabindex="-1"
            :srcdoc="html"
            class="pointer-events-none absolute top-0 left-0 h-[960px] origin-top-left border-0 bg-white"
            :style="{
                width: `${EMAIL_WIDTH}px`,
                transform: `scale(${scale})`,
            }"
        />
    </div>
</template>
