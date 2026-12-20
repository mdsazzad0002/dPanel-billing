<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import OrderDetails from '@/components/OrderDetails.vue';
import { index } from '@/routes/orders';
import type { OrderInvoice, OrderLine, OrderRow } from '@/types/order';

defineProps<{
    order: OrderRow & { coupon: string | null };
    items: OrderLine[];
    invoice: OrderInvoice | null;
    in_review: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Orders', href: index() }] },
});
</script>

<template>
    <Head :title="`Order #${order.id}`" />
    <OrderDetails
        :order="order"
        :items="items"
        :invoice="invoice"
        :in-review="in_review"
    />
</template>
