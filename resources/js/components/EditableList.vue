<script setup lang="ts">
import type { RouteDefinition } from '@/wayfinder';
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmButton from '@/components/ConfirmButton.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { fieldClass } from '@/lib/format';
import { t } from '@/lib/i18n';

type Item = { id: number; name: string; detail: string };

/** Create, rename and delete things that only have a name. */
const props = defineProps<{
    title: string;
    description: string;
    placeholder: string;
    items: Item[];
    types?: { value: string; label: string }[];
    canManage: boolean;
    deleteWarning: string;
    store: RouteDefinition<'post'>;
    update: (id: number) => RouteDefinition<'put'>;
    destroy: (id: number) => RouteDefinition<'delete'>;
}>();

const creating = useForm({ name: '', type: props.types?.[0]?.value ?? '' });
const renaming = useForm({ name: '' });
const editing = ref<number | null>(null);

const create = () =>
    creating.submit(props.store, {
        preserveScroll: true,
        onSuccess: () => creating.reset(),
    });

const edit = (item: Item) => {
    editing.value = item.id;
    renaming.name = item.name;
    renaming.clearErrors();
};

const rename = (item: Item) =>
    renaming.submit(props.update(item.id), {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
    });
</script>

<template>
    <section class="space-y-3">
        <div>
            <h2 class="font-medium">{{ title }}</h2>
            <p class="text-sm text-muted-foreground">{{ description }}</p>
        </div>

        <form
            v-if="canManage"
            class="flex max-w-xl flex-wrap gap-2"
            @submit.prevent="create"
        >
            <Input
                v-model="creating.name"
                class="min-w-40 flex-1"
                maxlength="100"
                :placeholder="placeholder"
                :aria-label="placeholder"
                required
            />
            <select
                v-if="types"
                v-model="creating.type"
                :aria-label="t('Type')"
                :class="fieldClass"
                class="max-w-32"
            >
                <option
                    v-for="type in types"
                    :key="type.value"
                    :value="type.value"
                >
                    {{ type.label }}
                </option>
            </select>
            <Button type="submit" :disabled="creating.processing">
                {{ t('Create') }}
            </Button>
            <InputError class="w-full" :message="creating.errors.name" />
        </form>

        <ul v-if="items.length > 0" class="divide-y rounded-lg border text-sm">
            <li v-for="item in items" :key="item.id" class="p-3">
                <form
                    v-if="editing === item.id"
                    class="flex flex-wrap gap-2"
                    @submit.prevent="rename(item)"
                >
                    <Input
                        v-model="renaming.name"
                        class="min-w-40 flex-1"
                        maxlength="100"
                        :aria-label="t('Name')"
                        required
                    />
                    <Button type="submit" :disabled="renaming.processing">
                        {{ t('Save') }}
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        @click="editing = null"
                    >
                        {{ t('Cancel') }}
                    </Button>
                    <InputError
                        class="w-full"
                        :message="renaming.errors.name"
                    />
                </form>
                <div v-else class="flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <p class="font-medium break-words">{{ item.name }}</p>
                        <p class="text-muted-foreground">{{ item.detail }}</p>
                    </div>
                    <div v-if="canManage" class="flex shrink-0">
                        <Button variant="ghost" size="sm" @click="edit(item)">
                            {{ t('Rename') }}
                        </Button>
                        <ConfirmButton
                            size="sm"
                            :label="t('Delete')"
                            :title="t('Delete :name?', { name: item.name })"
                            :description="deleteWarning"
                            :action="destroy(item.id)"
                        />
                    </div>
                </div>
            </li>
        </ul>
    </section>
</template>
