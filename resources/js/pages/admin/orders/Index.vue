<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import ListToolbar from '@/components/ListToolbar.vue';
import OrderStageBadge from '@/components/OrderStageBadge.vue';
import PageLinks from '@/components/PageLinks.vue';
import SortHeader from '@/components/SortHeader.vue';
import { openRow, useListQuery } from '@/composables/useListQuery';
import type { ListQuery } from '@/composables/useListQuery';
import { formatDate, formatMoney } from '@/lib/format';
import { index, show } from '@/routes/admin/orders';
import type { Paginated } from '@/types/billing';
import type { OrderRow } from '@/types/order';

const props = defineProps<{
    orders: Paginated<
        OrderRow & { customer: { id: number; name: string; email: string } }
    >;
    list: ListQuery;
    counts: Record<string, number>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'All orders', href: index() }] },
});

const { isLoading, change, type, sortBy } = useListQuery(
    index.url(),
    () => props.list,
);

const filters = [
    { value: '', label: 'All' },
    { value: 'problem', label: 'Needs attention' },
    { value: 'working', label: 'Being set up' },
    { value: 'unpaid', label: 'Waiting for payment' },
    { value: 'done', label: 'Ready' },
    { value: 'cancelled', label: 'Cancelled' },
];
</script>

<template>
    <Head title="All orders" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            title="All orders"
            description="What every customer ordered, and how far it is"
        />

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
                placeholder="Number, plan, domain, name or email"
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
                            <th class="hidden p-3 font-medium md:table-cell">
                                Customer
                            </th>
                            <SortHeader
                                class="hidden sm:table-cell"
                                column="created_at"
                                :list="list"
                                @sort="sortBy"
                                >Date</SortHeader
                            >
                            <th class="p-3 font-medium">Status</th>
                            <th class="p-3 text-right font-medium">Total</th>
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
                            <td class="hidden p-3 wrap-anywhere md:table-cell">
                                {{ order.customer.name }}
                                <div class="text-xs text-muted-foreground">
                                    {{ order.customer.email }}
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
