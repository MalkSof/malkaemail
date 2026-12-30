<script setup lang="ts">
import DesignThumbnail from '@/components/DesignThumbnail.vue';

type Design = { value: string; label: string; description?: string };

defineProps<{ groups: { label: string; designs: Design[] }[]; name: string }>();
const model = defineModel<string>({ required: true });
</script>

<template>
    <div class="space-y-5">
        <fieldset v-for="group in groups" :key="group.label">
            <legend class="mb-2 text-sm font-medium">{{ group.label }}</legend>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <label
                    v-for="design in group.designs"
                    :key="design.value"
                    class="relative cursor-pointer overflow-hidden rounded-lg border bg-card text-sm transition-shadow hover:shadow-md has-checked:border-primary has-checked:ring-2 has-checked:ring-primary has-focus-visible:ring-4 has-focus-visible:ring-ring/50"
                >
                    <input
                        v-model="model"
                        type="radio"
                        :name="name"
                        class="sr-only"
                        :value="design.value"
                    />
                    <DesignThumbnail :design="design.value" />
                    <span class="block border-t p-3">
                        <span class="block font-medium break-words">
                            {{ design.label }}
                        </span>
                        <span
                            v-if="design.description"
                            class="block text-muted-foreground"
                        >
                            {{ design.description }}
                        </span>
                    </span>
                </label>
            </div>
        </fieldset>
    </div>
</template>
