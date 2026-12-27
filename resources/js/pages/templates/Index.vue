<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import ConfirmButton from '@/components/ConfirmButton.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import { destroy as destroyImage } from '@/routes/images';
import { destroy, duplicate, edit, index, store } from '@/routes/templates';
import type { EmailImage, Team } from '@/types';

type Props = {
    currentTeam: Team;
    templates: { id: number; name: string; date: string }[];
    images: EmailImage[];
    starters: { name: string; label: string; description: string }[];
    canManage: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: t('Templates'), href: index(props.currentTeam.slug) },
        ],
    }),
});

const form = useForm({ name: '', starter: 'newsletter' });
const create = () => form.submit(store(props.currentTeam.slug));
</script>

<template>
    <Head :title="t('Templates')" />

    <div class="space-y-10 p-4">
        <Heading
            :title="t('Templates')"
            :description="t('Designs to reuse in your campaigns.')"
        />

        <form
            v-if="canManage"
            class="max-w-4xl space-y-4"
            @submit.prevent="create"
        >
            <fieldset class="space-y-2">
                <legend class="text-sm font-medium">
                    {{ t('New template: choose a base') }}
                </legend>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <label
                        v-for="starter in starters"
                        :key="starter.name"
                        class="cursor-pointer rounded-lg border p-3 text-sm has-checked:border-foreground has-checked:bg-muted has-focus-visible:ring-2"
                    >
                        <input
                            v-model="form.starter"
                            type="radio"
                            name="starter"
                            class="sr-only"
                            :value="starter.name"
                        />
                        <span class="font-medium">{{ starter.label }}</span>
                        <span class="block text-muted-foreground">
                            {{ starter.description }}
                        </span>
                    </label>
                </div>
            </fieldset>
            <div class="flex flex-wrap items-end gap-2">
                <div class="grid flex-1 gap-2">
                    <Label for="name">{{ t('Name') }}</Label>
                    <Input
                        id="name"
                        v-model="form.name"
                        maxlength="100"
                        :placeholder="t('For example: monthly newsletter')"
                        required
                    />
                </div>
                <Button
                    type="submit"
                    data-test="create-template"
                    :disabled="form.processing"
                >
                    {{ t('Create and design') }}
                </Button>
            </div>
            <InputError :message="form.errors.name ?? form.errors.starter" />
        </form>

        <p v-if="templates.length === 0" class="text-sm text-muted-foreground">
            {{ t('No templates yet.') }}
        </p>
        <ul v-else class="max-w-4xl divide-y rounded-lg border text-sm">
            <li
                v-for="template in templates"
                :key="template.id"
                class="flex flex-wrap items-center justify-between gap-2 p-3"
            >
                <div>
                    <p class="font-medium">{{ template.name }}</p>
                    <p class="text-muted-foreground">
                        {{ formatDate(template.date) }}
                    </p>
                </div>
                <div v-if="canManage" class="flex">
                    <Button variant="ghost" size="sm" as-child>
                        <Link :href="edit([currentTeam.slug, template.id])">
                            {{ t('Edit') }}
                        </Link>
                    </Button>
                    <Button variant="ghost" size="sm" as-child>
                        <Link
                            as="button"
                            :href="duplicate([currentTeam.slug, template.id])"
                        >
                            {{ t('Duplicate') }}
                        </Link>
                    </Button>
                    <ConfirmButton
                        size="sm"
                        :label="t('Delete')"
                        :title="t('Delete :name?', { name: template.name })"
                        :description="t('Your campaigns are not affected.')"
                        :action="destroy([currentTeam.slug, template.id])"
                    />
                </div>
            </li>
        </ul>

        <section v-if="images.length" class="space-y-3">
            <Heading
                variant="small"
                :title="t('Images')"
                :description="t('To add more, use the editor.')"
            />
            <ul class="flex flex-wrap gap-3">
                <li
                    v-for="image in images"
                    :key="image.id"
                    class="w-40 rounded-lg border p-2 text-sm"
                >
                    <img
                        :src="image.src"
                        :alt="image.name"
                        loading="lazy"
                        class="h-28 w-full rounded object-contain"
                    />
                    <p class="truncate" :title="image.name">
                        {{ image.name }}
                    </p>
                    <ConfirmButton
                        v-if="canManage"
                        size="sm"
                        :label="t('Delete')"
                        :title="t('Delete :name?', { name: image.name })"
                        :description="
                            t(
                                'It will also disappear from the templates and from the emails already sent.',
                            )
                        "
                        :action="destroyImage([currentTeam.slug, image.id])"
                    />
                </li>
            </ul>
        </section>
    </div>
</template>
