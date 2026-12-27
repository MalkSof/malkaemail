<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import type { CampaignSummary } from '@/types';

const props = defineProps<{
    campaign: Pick<CampaignSummary, 'status' | 'statusLabel' | 'hasProblem'>;
}>();

const variant = () => {
    if (props.campaign.hasProblem) {
        return 'destructive';
    }

    return ['sending', 'preparing'].includes(props.campaign.status)
        ? 'default'
        : 'secondary';
};
</script>

<template>
    <Badge :variant="variant()">{{ campaign.statusLabel }}</Badge>
</template>
