<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import ListToolbar from '@/components/ListToolbar.vue';
import OrderStageBadge from '@/components/OrderStageBadge.vue';
import PageLinks from '@/components/PageLinks.vue';
import SortHeader from '@/components/SortHeader.vue';
import { Button } from '@/components/ui/button';
import { openRow, useListQuery } from '@/composables/useListQuery';
import type { ListQuery } from '@/composables/useListQuery';
import { formatDate, formatMoney } from '@/lib/format';
import { home } from '@/routes';
import { show as showInvoice } from '@/routes/invoices';
import { index, show } from '@/routes/orders';
import type { Paginated } from '@/types/billing';
import type { OrderRow } from '@/types/order';

const props = defineProps<{
    orders: Paginated<OrderRow>;
    list: ListQuery;
    counts: Record<string, number>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Orders', href: index() }] },
});

const { isLoading, change, type, sortBy } = useListQuery(
    index.url(),
    () => props.list,
);

const filters = [
    { value: '', label: 'All' },
    { value: 'unpaid', label: 'Waiting for payment' },
    { value: 'working', label: 'Being set up' },
    { value: 'done', label: 'Ready' },
    { value: 'cancelled', label: 'Cancelled' },
];
</script>

<template>
    <Head title="Orders" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <div class="flex flex-wrap items-start justify-between gap-x-4">
            <Heading
                title="Orders"
                description="What you ordered, and how far it is"
            />
            <Button as-child
                ><Link :href="`${home.url()}#plans`">New order</Link></Button
            >
        </div>

        <div
            v-if="!counts['']"
            class="rounded-2xl border border-dashed bg-card/50 p-10 text-center text-sm text-muted-foreground"
        >
            No orders yet.
        </div>

        <div
            v-else
            class="overflow-hidden rounded-2xl border bg-card shadow-sm"
        >
            <ListToolbar
                :filters="filters"
                :counts="counts"
                :filter="list.filter"
                :search="list.search"
                placeholder="Number, plan or domain"
                :is-loading="isLoading"
                @filter="change({ filter: $event })"
                @search="type"
            />
            <div
                class="overflow-x-auto transition-opacity"
                :class="{ 'opacity-60': isLoading }"
                :aria-busy="isLoading"
            >
                <table class="w-full text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="p-3 font-medium">Order</th>
                            <SortHeader
                                class="hidden sm:table-cell"
                                column="created_at"
                                :list="list"
                                @sort="sortBy"
                                >Date</SortHeader
                            >
                            <th class="p-3 font-medium">Status</th>
                            <th class="p-3 text-right font-medium">Total</th>
                            <th class="hidden p-3 sm:table-cell">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="order in orders.data"
                            :key="order.id"
                            class="cursor-pointer border-b transition-colors last:border-0 hover:bg-muted/50"
                            @click="openRow($event, show.url(order.id))"
                        >
                            <td class="p-3">
                                <Link
                                    :href="show(order.id)"
                                    class="font-medium whitespace-nowrap underline-offset-4 hover:underline"
                                    >#{{ order.id }}</Link
                                >
                                <div
                                    class="text-xs wrap-anywhere text-muted-foreground"
                                >
                                    {{ order.titles.join(', ') }}
                                </div>
                            </td>
                            <td
                                class="hidden p-3 whitespace-nowrap tabular-nums sm:table-cell"
                            >
                                {{ formatDate(order.created_at) }}
                            </td>
                            <td class="p-3">
                                <OrderStageBadge :stage="order.stage" />
                            </td>
                            <td
                                class="p-3 text-right font-medium whitespace-nowrap tabular-nums"
                            >
                                {{ formatMoney(order.total, order.currency) }}
                            </td>
                            <td class="hidden p-3 text-right sm:table-cell">
                                <Button
                                    v-if="
                                        order.stage === 'unpaid' &&
                                        order.invoice_id
                                    "
                                    size="sm"
                                    as-child
                                    ><Link
                                        :href="showInvoice(order.invoice_id)"
                                        :aria-label="`Pay order ${order.id}`"
                                        >Pay</Link
                                    ></Button
                                >
                            </td>
                        </tr>
                        <tr v-if="!orders.data.length">
                            <td
                                colspan="5"
                                class="p-10 text-center text-muted-foreground"
                            >
                                Nothing found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <PageLinks :page="orders" />
    </div>
</template>
