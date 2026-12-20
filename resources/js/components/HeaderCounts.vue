<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { LifeBuoy, ReceiptText } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { index as adminInvoices } from '@/routes/admin/invoices';
import { index as adminTickets } from '@/routes/admin/tickets';
import { index as invoices } from '@/routes/invoices';
import { index as tickets } from '@/routes/tickets';

/** What waits for you, next to your name: invoices and tickets. */
const page = usePage();

const items = computed(() => {
    const todo = page.props.staff_todo;
    const open = page.props.open_tickets;

    return [
        todo
            ? {
                  icon: ReceiptText,
                  label: 'Payments to check',
                  count: todo.invoices,
                  href: adminInvoices({ query: { filter: 'review' } }),
              }
            : {
                  icon: ReceiptText,
                  label: 'Unpaid invoices',
                  count: page.props.unpaid_invoices,
                  href: invoices(),
              },
        open !== null
            ? {
                  icon: LifeBuoy,
                  label: 'Tickets that wait for an answer',
                  count: open,
                  href: adminTickets(),
              }
            : {
                  icon: LifeBuoy,
                  label: 'Answered tickets',
                  count: page.props.answered_tickets,
                  href: tickets(),
              },
    ];
});
</script>

<template>
    <Button
        v-for="item in items"
        :key="item.label"
        variant="ghost"
        size="icon"
        class="relative size-9"
        :class="{ 'max-sm:hidden': !item.count }"
        as-child
    >
        <Link
            :href="item.href"
            :title="item.label"
            :aria-label="`${item.label}: ${item.count}`"
        >
            <component :is="item.icon" class="size-5" aria-hidden="true" />
            <span
                v-if="item.count"
                class="absolute -top-0.5 -right-0.5 flex h-4.5 min-w-4.5 items-center justify-center rounded-full bg-red-600 px-1 text-[0.6875rem] leading-none font-semibold text-white tabular-nums"
                aria-hidden="true"
                >{{ item.count > 99 ? '99+' : item.count }}</span
            >
        </Link>
    </Button>
</template>
