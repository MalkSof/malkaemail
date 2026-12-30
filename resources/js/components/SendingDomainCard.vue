<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { check, destroy, test } from '@/routes/teams/domains';
import type { DnsRecord, SendingDomain } from '@/types';

const props = defineProps<{
    domain: SendingDomain;
    teamSlug: string;
    needsSelector: boolean;
}>();

const copied = ref<string | null>(null);

const purposes: Record<DnsRecord['purpose'], string> = {
    ownership: t('Ownership'),
    dkim: t('Signature (DKIM)'),
    spf: t('Return path (SPF)'),
    dmarc: t('Policy (DMARC)'),
};

function status(purpose: DnsRecord['purpose']): string {
    if (purpose === 'spf') {
        return t('Recommended');
    }

    const found = {
        ownership: props.domain.ownershipVerified,
        dkim: props.domain.dkimVerified,
        dmarc: props.domain.dmarcFound,
    }[purpose];

    return found ? t('Found') : t('Not found yet');
}

async function copy(text: string) {
    await navigator.clipboard.writeText(text);
    copied.value = text;
}
</script>

<template>
    <article
        class="space-y-4 rounded-xl border bg-card p-5"
        data-test="domain-card"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="font-medium break-all">{{ domain.name }}</h3>
            <Badge
                class="border-transparent"
                :class="
                    domain.verified
                        ? 'bg-success-soft text-success'
                        : 'bg-warning-soft text-warning'
                "
            >
                {{ domain.verified ? t('Verified') : t('Pending') }}
            </Badge>
        </div>

        <p v-if="domain.inConflict" class="text-sm text-destructive">
            {{
                t(
                    'Another company already verified this domain. It must remove it first.',
                )
            }}
        </p>
        <p
            v-if="needsSelector && !domain.dkimSelector"
            class="text-sm text-destructive"
        >
            {{
                t(
                    'Without a DKIM selector this domain cannot be verified. Remove it and add it again with one.',
                )
            }}
        </p>

        <details :open="!domain.verified" class="space-y-3 text-sm">
            <summary class="cursor-pointer font-medium">
                {{ t('DNS records') }}
            </summary>
            <p class="text-muted-foreground">
                {{
                    t(
                        'Publish these records where you manage your domain. Changes can take up to 72 hours.',
                    )
                }}
                {{ t('If you already have a DMARC record, keep yours.') }}
            </p>
            <ul class="divide-y rounded-md border">
                <li
                    v-for="record in domain.records"
                    :key="record.type + record.name"
                    class="space-y-1 p-3"
                >
                    <p class="flex justify-between gap-2">
                        <span class="font-medium">
                            {{ purposes[record.purpose] }} · {{ record.type }}
                        </span>
                        <span class="text-muted-foreground">
                            {{ status(record.purpose) }}
                        </span>
                    </p>
                    <div
                        v-for="text in [record.name, record.value]"
                        :key="text"
                        class="flex items-start justify-between gap-2"
                    >
                        <code class="text-xs break-all">{{ text }}</code>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="copy(text)"
                        >
                            {{ copied === text ? t('Copied') : t('Copy') }}
                        </Button>
                    </div>
                </li>
            </ul>
        </details>

        <div class="flex flex-wrap gap-2">
            <Form
                v-bind="check.form([teamSlug, domain.id])"
                :options="{ preserveScroll: true }"
                v-slot="{ processing }"
            >
                <Button type="submit" variant="outline" :disabled="processing">
                    {{ t('Check now') }}
                </Button>
            </Form>
            <Form
                v-if="domain.verified"
                v-bind="test.form([teamSlug, domain.id])"
                :options="{ preserveScroll: true }"
                v-slot="{ processing }"
            >
                <Button type="submit" variant="outline" :disabled="processing">
                    {{ t('Send me a test') }}
                </Button>
            </Form>
            <Dialog>
                <DialogTrigger as-child>
                    <Button variant="ghost">{{ t('Remove') }}</Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {{ t('Remove :name?', { name: domain.name }) }}
                        </DialogTitle>
                        <DialogDescription>
                            {{
                                t(
                                    'You will not be able to send from this domain.',
                                )
                            }}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button variant="secondary">
                                {{ t('Cancel') }}
                            </Button>
                        </DialogClose>
                        <Form
                            v-bind="destroy.form([teamSlug, domain.id])"
                            v-slot="{ processing }"
                        >
                            <Button
                                type="submit"
                                variant="destructive"
                                :disabled="processing"
                            >
                                {{ t('Remove') }}
                            </Button>
                        </Form>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    </article>
</template>
