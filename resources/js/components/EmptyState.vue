<script setup lang="ts">
import type { Component } from 'vue';

/** What to show, and what to do next, when there is nothing yet. */
defineProps<{ icon: Component; title: string; description?: string }>();
</script>

<template>
    <div
        class="flex flex-col items-center gap-4 rounded-xl border border-dashed bg-muted/50 px-6 py-12 text-center"
    >
        <span
            class="flex size-12 items-center justify-center rounded-full bg-secondary text-primary"
        >
            <component :is="icon" class="size-6" aria-hidden="true" />
        </span>
        <div class="max-w-md space-y-1">
            <p class="font-semibold">{{ title }}</p>
            <p v-if="description" class="text-sm text-muted-foreground">
                {{ description }}
            </p>
        </div>
        <div v-if="$slots.default" class="flex flex-wrap justify-center gap-2">
            <slot />
        </div>
    </div>
</template>
