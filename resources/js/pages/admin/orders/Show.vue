<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import OrderDetails from '@/components/OrderDetails.vue';
import { show as showCustomer } from '@/routes/admin/customers';
import { index } from '@/routes/admin/orders';
import type { OrderInvoice, OrderLine, OrderRow } from '@/types/order';

defineProps<{
    order: OrderRow & { coupon: string | null };
    items: OrderLine[];
    invoice: OrderInvoice | null;
    in_review: boolean;
    customer: { id: number; name: string; email: string };
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'All orders', href: index() }] },
});
</script>

<template>
    <Head :title="`Order #${order.id}`" />
    <OrderDetails
        :order="order"
        :items="items"
        :invoice="invoice"
        :in-review="in_review"
        for-staff
    >
        <template #aside>
            <div
                class="min-w-0 rounded-xl border bg-card px-4 py-2 text-sm shadow-sm"
            >
                <p class="text-xs text-muted-foreground">Customer</p>
                <Link
                    :href="showCustomer(customer.id)"
                    class="font-medium wrap-anywhere underline underline-offset-4"
                    >{{ customer.name }}</Link
                >
                <p class="wrap-anywhere text-muted-foreground">
                    {{ customer.email }}
                </p>
            </div>
        </template>
    </OrderDetails>
</template>
