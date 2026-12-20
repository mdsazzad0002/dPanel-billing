<script setup lang="ts">
import { formatMoney } from '@/lib/format';
import type { CartQuote } from '@/types/order';

/** Discount, tax and total, under the lines of an order. */
defineProps<{ quote: CartQuote; currency: string; coupon?: string | null }>();
</script>

<template>
    <template v-if="quote.discount">
        <dt>Coupon {{ coupon }}</dt>
        <dd>-{{ formatMoney(quote.discount, currency) }}</dd>
    </template>
    <template v-if="quote.tax_rate">
        <dt>{{ quote.tax_name }} ({{ quote.tax_rate / 100 }}%)</dt>
        <dd>{{ formatMoney(quote.tax, currency) }}</dd>
    </template>
    <dt class="border-t pt-4 text-base font-semibold">Total</dt>
    <dd class="border-t pt-3 text-xl font-semibold">
        {{ formatMoney(quote.total, currency) }}
    </dd>
</template>
