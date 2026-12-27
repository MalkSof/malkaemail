<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { fieldClass } from '@/lib/format';
import { t } from '@/lib/i18n';
import { store } from '@/routes/abuse';

const props = defineProps<{ reference: string }>();

defineOptions({
    layout: () => ({
        title: t('Report an email'),
        description: t(
            'Did you receive an email that you did not ask for, or that looks like a scam? Tell us.',
        ),
    }),
});

const form = useForm({
    message: '',
    email: '',
    reference: props.reference,
    website: '',
});
</script>

<template>
    <Head :title="t('Report an email')" />

    <p v-if="form.wasSuccessful" role="status" class="text-center text-sm">
        {{ t('Thank you. We are going to review it.') }}
    </p>
    <form
        v-else
        class="grid gap-6"
        @submit.prevent="form.submit(store(), { preserveState: true })"
    >
        <div class="grid gap-2">
            <Label for="message">{{ t('What happened?') }}</Label>
            <textarea
                id="message"
                v-model="form.message"
                rows="5"
                maxlength="5000"
                :class="[fieldClass, 'h-auto']"
                required
            />
            <p v-if="!reference" class="text-sm text-muted-foreground">
                {{ t('Include who sent it and the subject.') }}
            </p>
            <InputError :message="form.errors.message" />
        </div>
        <div class="grid gap-2">
            <Label for="email">{{ t('Your email, if you want') }}</Label>
            <Input
                id="email"
                v-model="form.email"
                type="email"
                maxlength="254"
                autocomplete="email"
            />
            <InputError :message="form.errors.email" />
        </div>
        <div class="hidden" aria-hidden="true">
            <input
                v-model="form.website"
                name="website"
                tabindex="-1"
                autocomplete="off"
            />
        </div>
        <Button type="submit" :disabled="form.processing">
            {{ t('Send report') }}
        </Button>
    </form>
</template>
