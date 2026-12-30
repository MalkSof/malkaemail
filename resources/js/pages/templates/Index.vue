<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import ConfirmButton from '@/components/ConfirmButton.vue';
import DesignPicker from '@/components/DesignPicker.vue';
import DesignThumbnail from '@/components/DesignThumbnail.vue';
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
const bases = [
    {
        label: t('New template: choose a base'),
        designs: props.starters.map(({ name, ...starter }) => ({
            value: name,
            ...starter,
        })),
    },
];
const create = () => form.submit(store(props.currentTeam.slug));
</script>

<template>
    <Head :title="t('Templates')" />

    <div class="mx-auto w-full max-w-5xl space-y-10 px-4 py-6 md:px-8">
        <Heading
            :title="t('Templates')"
            :description="t('Designs to reuse in your campaigns.')"
        />

        <ul
            v-if="templates.length"
            class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3"
        >
            <li
                v-for="template in templates"
                :key="template.id"
                class="flex flex-col overflow-hidden rounded-xl border bg-card text-sm"
            >
                <DesignThumbnail :key="template.date" :design="template.id" />
                <div class="flex flex-1 flex-col gap-3 border-t p-4">
                    <div class="flex-1">
                        <h2 class="font-semibold break-words">
                            {{ template.name }}
                        </h2>
                        <p class="text-muted-foreground">
                            {{ formatDate(template.date) }}
                        </p>
                    </div>
                    <div v-if="canManage" class="-mb-1 flex flex-wrap gap-1">
                        <Button variant="secondary" size="sm" as-child>
                            <Link :href="edit([currentTeam.slug, template.id])">
                                {{ t('Edit') }}
                            </Link>
                        </Button>
                        <Button variant="ghost" size="sm" as-child>
                            <Link
                                as="button"
                                :href="
                                    duplicate([currentTeam.slug, template.id])
                                "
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
                </div>
            </li>
        </ul>

        <form
            v-if="canManage"
            class="space-y-5 rounded-xl border bg-muted/50 p-5"
            @submit.prevent="create"
        >
            <DesignPicker
                v-model="form.starter"
                name="starter"
                :groups="bases"
            />
            <div class="flex flex-wrap items-end gap-2">
                <div class="grid min-w-48 flex-1 gap-2">
                    <Label for="name">{{ t('Name') }}</Label>
                    <Input
                        id="name"
                        v-model="form.name"
                        maxlength="100"
                        class="bg-card"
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

        <p
            v-if="!canManage && templates.length === 0"
            class="text-sm text-muted-foreground"
        >
            {{ t('No templates yet.') }}
        </p>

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
