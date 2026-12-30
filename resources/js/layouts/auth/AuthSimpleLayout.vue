<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="flex min-h-svh flex-col items-center justify-center gap-6 bg-secondary px-4 py-10 dark:bg-background"
    >
        <Link :href="home()" class="flex items-center gap-2.5 font-semibold">
            <span
                class="flex size-9 items-center justify-center rounded-lg bg-primary text-primary-foreground"
            >
                <AppLogoIcon class="size-6" />
            </span>
            {{ $page.props.name }}
        </Link>
        <main
            class="w-full max-w-md overflow-hidden rounded-2xl border bg-card shadow-lg shadow-foreground/5"
        >
            <div class="h-2.5 [background:var(--stripes)]" aria-hidden="true" />
            <div class="space-y-8 p-6 sm:p-9">
                <header class="space-y-1.5 text-center">
                    <h1 class="text-2xl font-semibold tracking-tight">
                        {{ title }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        {{ description }}
                    </p>
                </header>
                <slot />
            </div>
        </main>
    </div>
</template>
