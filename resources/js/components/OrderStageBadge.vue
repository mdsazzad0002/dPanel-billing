<script setup lang="ts">
import StatusPill from '@/components/StatusPill.vue';
import type { Tone } from '@/components/StatusPill.vue';
import type { OrderStage } from '@/types/order';

defineProps<{ stage: OrderStage }>();

const looks: Record<OrderStage, { tone: Tone; label: string }> = {
    unpaid: { tone: 'amber', label: 'Waiting for payment' },
    working: { tone: 'sky', label: 'Being set up' },
    problem: { tone: 'red', label: 'Needs attention' },
    done: { tone: 'green', label: 'Ready' },
    cancelled: { tone: 'gray', label: 'Cancelled' },
};
</script>

<template>
    <StatusPill :tone="looks[stage].tone">{{ looks[stage].label }}</StatusPill>
</template>
