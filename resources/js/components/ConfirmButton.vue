<script setup lang="ts">
import type { RouteDefinition } from '@/wayfinder';
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import type { ButtonVariants } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { t } from '@/lib/i18n';

/** A button that explains the consequence and asks before acting. */
const props = defineProps<{
    label: string;
    title: string;
    description: string;
    action: RouteDefinition<'delete'> | RouteDefinition<'post'>;
    data?: Record<string, string | number | number[]>;
    variant?: ButtonVariants['variant'];
    size?: ButtonVariants['size'];
}>();

const open = ref(false);
const processing = ref(false);

function confirm() {
    router.visit(props.action.url, {
        method: props.action.method,
        data: props.data ?? {},
        preserveScroll: true,
        onStart: () => (processing.value = true),
        onSuccess: () => (open.value = false),
        onFinish: () => (processing.value = false),
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogTrigger as-child>
            <Button type="button" :variant="variant ?? 'ghost'" :size="size">
                {{ label }}
            </Button>
        </DialogTrigger>
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription>{{ description }}</DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button variant="secondary">{{ t('Cancel') }}</Button>
                </DialogClose>
                <Button
                    variant="destructive"
                    data-test="confirm"
                    :disabled="processing"
                    @click="confirm"
                >
                    {{ label }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
