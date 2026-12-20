<script setup lang="ts">
import { Link, usePoll } from '@inertiajs/vue3';
import { CircleCheck, Clock, Globe, Server, TriangleAlert } from '@lucide/vue';
import { computed, onUnmounted, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InvoiceStatusBadge from '@/components/InvoiceStatusBadge.vue';
import OrderStageBadge from '@/components/OrderStageBadge.vue';
import OrderSteps from '@/components/OrderSteps.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatMoney } from '@/lib/format';
import { show as adminDomain } from '@/routes/admin/domains';
import { show as adminInvoice } from '@/routes/admin/invoices';
import { show as adminService } from '@/routes/admin/services';
import { show as ownDomain } from '@/routes/domains';
import { show as ownInvoice } from '@/routes/invoices';
import { show as soldService } from '@/routes/reseller/services';
import { show as ownService } from '@/routes/services';
import type { OrderInvoice, OrderLine, OrderRow } from '@/types/order';

/** One order: for the customer, and for the staff with what went wrong. */
const props = defineProps<{
    order: OrderRow & { coupon: string | null };
    items: OrderLine[];
    invoice: OrderInvoice | null;
    inReview: boolean;
    forStaff?: boolean;
}>();

const whoGets = computed(() => {
    if (props.items.some((item) => item.is_gift)) {
        return 'the person you bought it for gets';
    }

    return props.items.some((item) => item.is_resold)
        ? 'your customer gets'
        : 'you will get';
});
const step = computed(() => {
    switch (props.order.stage) {
        case 'unpaid':
            return 2;
        case 'done':
            return 4;
        default:
            return 3;
    }
});

// Hosting is ready within seconds, so the page looks again by itself. Not for
// ever: a domain can wait for the staff for days.
const { start, stop } = usePoll(3000, {}, { autoStart: false });
let giveUp: ReturnType<typeof setTimeout> | undefined;
watch(
    () => props.order.stage === 'working',
    (isWorking) => {
        clearTimeout(giveUp);
        stop();

        if (isWorking && typeof window !== 'undefined') {
            start();
            giveUp = setTimeout(stop, 120_000);
        }
    },
    { immediate: true },
);
onUnmounted(() => clearTimeout(giveUp));

const explanation = computed(() => {
    if (props.forStaff) {
        return props.order.stage === 'problem'
            ? 'It is paid, but something did not work. Open the item to fix it and try again.'
            : null;
    }

    switch (props.order.stage) {
        case 'unpaid':
            return props.inReview
                ? 'We are checking your payment. You will get an email.'
                : 'We start on it as soon as it is paid.';
        case 'working':
            return `Thank you, it is paid. We are setting it up, and ${whoGets.value} an email when it is ready.`;
        case 'cancelled':
            return 'This order was cancelled. You can order again at any time.';
        default:
            return null;
    }
});

const open = (item: OrderLine) => {
    const id = item.target_id as number;

    if (item.type === 'domain') {
        return props.forStaff ? adminDomain(id) : ownDomain(id);
    }

    if (props.forStaff) {
        return adminService(id);
    }

    return item.is_resold ? soldService(id) : ownService(id);
};
const invoicePage = (id: number) =>
    props.forStaff ? adminInvoice(id) : ownInvoice(id);
</script>

<template>
    <div class="mx-auto w-full max-w-5xl space-y-6 px-4 py-6 sm:px-6 lg:py-8">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <Heading
                    :title="`Order #${order.id}`"
                    :description="`Placed ${formatDateTime(order.created_at)}`"
                />
                <OrderStageBadge :stage="order.stage" />
            </div>
            <slot name="aside" />
        </div>

        <section
            v-if="order.stage !== 'cancelled' || explanation"
            class="space-y-4 rounded-2xl border bg-card p-5 shadow-sm sm:p-6"
        >
            <OrderSteps v-if="order.stage !== 'cancelled'" :current="step" />
            <p v-if="explanation" class="text-sm text-muted-foreground">
                {{ explanation }}
            </p>
            <Button
                v-if="!forStaff && invoice?.balance && !inReview"
                size="lg"
                as-child
            >
                <Link :href="invoicePage(invoice.id)"
                    >Pay
                    {{ formatMoney(invoice.balance, invoice.currency) }}</Link
                >
            </Button>
            <Button v-else-if="forStaff && inReview && invoice" as-child>
                <Link :href="invoicePage(invoice.id)">Check the payment</Link>
            </Button>
        </section>

        <section
            class="overflow-hidden rounded-2xl border bg-card shadow-sm"
            aria-labelledby="items-title"
        >
            <h2
                id="items-title"
                class="border-b bg-muted/30 px-4 py-3 font-semibold sm:px-6"
            >
                What was ordered
            </h2>
            <ul class="divide-y">
                <li
                    v-for="item in items"
                    :key="item.key"
                    class="flex flex-wrap items-center gap-x-4 gap-y-3 px-4 py-4 sm:px-6"
                >
                    <span
                        class="hidden size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary sm:flex"
                    >
                        <component
                            :is="item.type === 'domain' ? Globe : Server"
                            class="size-5"
                            aria-hidden="true"
                        />
                    </span>
                    <div class="min-w-0 flex-1 basis-48">
                        <p class="font-medium wrap-anywhere">
                            {{ item.title }}
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{ item.what }},
                            {{ formatMoney(item.amount, order.currency) }}
                        </p>
                        <p
                            v-if="item.error"
                            class="mt-1 flex gap-1.5 text-sm wrap-anywhere text-red-700 dark:text-red-300"
                        >
                            <TriangleAlert
                                class="mt-0.5 size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {{ item.error }}
                        </p>
                    </div>
                    <p
                        v-if="item.is_done"
                        class="flex items-center gap-1.5 text-sm text-emerald-700 dark:text-emerald-300"
                    >
                        <CircleCheck class="size-4" aria-hidden="true" /> Done
                        {{ formatDateTime(item.done_at) }}
                    </p>
                    <p
                        v-else-if="order.stage === 'working' && !item.error"
                        class="flex items-center gap-1.5 text-sm text-muted-foreground"
                    >
                        <Clock class="size-4" aria-hidden="true" /> We are
                        working on it
                    </p>
                    <Button
                        v-if="item.target_id"
                        size="sm"
                        :variant="item.error ? 'default' : 'outline'"
                        as-child
                    >
                        <Link
                            :href="open(item)"
                            :aria-label="`Open ${item.title}`"
                            >Open</Link
                        >
                    </Button>
                </li>
            </ul>
            <div
                class="flex items-baseline justify-between gap-4 border-t bg-muted/30 px-4 py-3 sm:px-6"
            >
                <p class="text-sm text-muted-foreground">
                    Total, with tax<template v-if="order.coupon"
                        >, coupon {{ order.coupon }}</template
                    >
                </p>
                <p class="text-lg font-bold tabular-nums">
                    {{ formatMoney(order.total, order.currency) }}
                </p>
            </div>
        </section>

        <section
            v-if="invoice"
            class="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-2xl border bg-card px-4 py-4 shadow-sm sm:px-6"
            aria-labelledby="invoice-title"
        >
            <h2 id="invoice-title" class="font-semibold">Invoice</h2>
            <Link
                :href="invoicePage(invoice.id)"
                class="font-medium break-all underline underline-offset-4"
                >{{ invoice.number }}</Link
            >
            <InvoiceStatusBadge :invoice="invoice" />
        </section>
    </div>
</template>
