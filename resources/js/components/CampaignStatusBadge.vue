<script setup lang="ts">
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import type { CampaignSummary } from '@/types';

const props = defineProps<{
    campaign: Pick<CampaignSummary, 'status' | 'statusLabel' | 'hasProblem'>;
}>();

const colors: Record<CampaignSummary['status'], string> = {
    draft: 'bg-secondary text-secondary-foreground',
    scheduled: 'bg-secondary text-primary',
    preparing: 'bg-primary text-primary-foreground',
    sending: 'bg-primary text-primary-foreground',
    paused: 'bg-warning-soft text-warning',
    completed: 'bg-success-soft text-success',
    cancelled: 'bg-secondary text-muted-foreground',
};

const color = computed(() =>
    props.campaign.hasProblem
        ? 'bg-danger-soft text-destructive-foreground'
        : colors[props.campaign.status],
);
</script>

<template>
    <Badge class="border-transparent" :class="color">
        {{ campaign.statusLabel }}
    </Badge>
</template>
