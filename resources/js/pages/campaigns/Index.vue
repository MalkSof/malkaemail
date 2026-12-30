<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Send } from '@lucide/vue';
import { computed } from 'vue';
import CampaignList from '@/components/CampaignList.vue';
import DesignPicker from '@/components/DesignPicker.vue';
import EmptyState from '@/components/EmptyState.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PageLinks from '@/components/PageLinks.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { index, store } from '@/routes/campaigns';
import type {
    CampaignCounts,
    CampaignSummary,
    Option,
    Paginated,
    Team,
} from '@/types';

type Props = {
    currentTeam: Team;
    campaigns: Paginated<CampaignSummary & { counts: CampaignCounts }>;
    templates: Option[];
    starters: { name: string; label: string; description: string }[];
    canManage: boolean;
};

const props = defineProps<Props>();

defineOptions({
    layout: (props: Props) => ({
        breadcrumbs: [
            { title: t('Campaigns'), href: index(props.currentTeam.slug) },
        ],
    }),
});

const page = usePage();
// In the address, so the menu can open it and the back button closes it.
const creating = computed(
    () =>
        props.canManage &&
        new URLSearchParams(page.url.split('?')[1]).has('new'),
);
const form = useForm({ name: '', design: 'newsletter' });

const designs = computed(() => [
    ...(props.templates.length
        ? [
              {
                  label: t('Your templates'),
                  designs: props.templates.map(({ id, name }) => ({
                      value: String(id),
                      label: name,
                  })),
              },
          ]
        : []),
    {
        label: t('Ready to use'),
        designs: props.starters.map(({ name, ...starter }) => ({
            value: name,
            ...starter,
        })),
    },
]);
const newCampaign = index(props.currentTeam.slug, { query: { new: 1 } });
</script>

<template>
    <Head :title="creating ? t('New campaign') : t('Campaigns')" />

    <form
        v-if="creating"
        class="mx-auto flex w-full max-w-5xl flex-1 flex-col"
        @submit.prevent="form.submit(store(currentTeam.slug))"
    >
        <div class="flex-1 space-y-6 px-4 py-6 md:px-8">
            <Heading
                :title="t('New campaign')"
                :description="
                    t('Give it a name and choose where to start from.')
                "
            />
            <div class="grid max-w-xl gap-2">
                <Label for="name">{{ t('Name') }}</Label>
                <Input
                    id="name"
                    v-model="form.name"
                    v-focus
                    maxlength="100"
                    class="h-11"
                    :placeholder="t('For example: May offers')"
                    required
                />
                <p class="text-sm text-muted-foreground">
                    {{ t('Only you see it.') }}
                </p>
                <InputError :message="form.errors.name" />
            </div>
            <DesignPicker
                v-model="form.design"
                name="design"
                :groups="designs"
            />
            <InputError :message="form.errors.design" />
        </div>
        <div
            class="sticky bottom-0 z-10 flex justify-end gap-2 border-t bg-background px-4 py-3 md:px-8"
        >
            <Button variant="ghost" as-child>
                <Link :href="index(currentTeam.slug)">{{ t('Cancel') }}</Link>
            </Button>
            <Button
                type="submit"
                data-test="create-campaign"
                :disabled="form.processing"
            >
                {{ t('Create campaign') }}
            </Button>
        </div>
    </form>

    <div v-else class="mx-auto w-full max-w-5xl space-y-6 px-4 py-6 md:px-8">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <Heading
                :title="t('Campaigns')"
                :description="t('Write once and reach all your contacts.')"
            />
            <Button v-if="canManage && campaigns.data.length" as-child>
                <Link :href="newCampaign">{{ t('New campaign') }}</Link>
            </Button>
        </div>

        <EmptyState
            v-if="campaigns.data.length === 0"
            :icon="Send"
            :title="t('Send your first campaign')"
            :description="t('Choose a design, change the texts and send.')"
        >
            <Button v-if="canManage" as-child>
                <Link :href="newCampaign">{{ t('New campaign') }}</Link>
            </Button>
        </EmptyState>
        <CampaignList
            v-else
            :campaigns="campaigns.data"
            :team-slug="currentTeam.slug"
        />
        <PageLinks
            :previous-page-url="campaigns.prev_page_url"
            :next-page-url="campaigns.next_page_url"
        />
    </div>
</template>
