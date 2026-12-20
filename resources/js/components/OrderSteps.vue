<script setup lang="ts">
import { Check } from '@lucide/vue';

/** Where an order is: 1 to 3, and 4 when everything is done. */
defineProps<{ current: 1 | 2 | 3 | 4 }>();

const steps = ['Your order', 'Payment', 'Ready to use'];
</script>

<template>
    <ol class="flex w-full max-w-2xl items-center" aria-label="Order progress">
        <li
            v-for="(step, index) in steps"
            :key="step"
            class="flex items-center gap-2 text-sm"
            :class="[
                index < steps.length - 1 ? 'flex-1' : '',
                index + 1 > current ? 'text-muted-foreground' : 'font-medium',
            ]"
            :aria-current="index + 1 === current ? 'step' : undefined"
        >
            <span
                class="flex size-7 shrink-0 items-center justify-center rounded-full border text-xs font-semibold tabular-nums"
                :class="
                    index + 1 < current
                        ? 'border-emerald-600 bg-emerald-600 text-white'
                        : index + 1 === current
                          ? 'border-primary bg-primary text-primary-foreground'
                          : 'bg-card'
                "
            >
                <template v-if="index + 1 < current">
                    <Check class="size-4" aria-hidden="true" />
                    <span class="sr-only">Done:</span>
                </template>
                <template v-else>{{ index + 1 }}</template>
            </span>
            <span
                :class="index + 1 === current ? '' : 'max-sm:sr-only'"
                class="whitespace-nowrap"
                >{{ step }}</span
            >
            <span
                v-if="index < steps.length - 1"
                class="mx-2 h-px min-w-4 flex-1 sm:mx-3"
                :class="index + 1 < current ? 'bg-emerald-600' : 'bg-border'"
                aria-hidden="true"
            ></span>
        </li>
    </ol>
</template>
