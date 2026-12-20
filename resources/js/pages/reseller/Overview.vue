<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CirclePause, HardDrive, ReceiptText, Users } from '@lucide/vue';
import DashboardTile from '@/components/DashboardTile.vue';
import Heading from '@/components/Heading.vue';
import SoldServiceTable from '@/components/SoldServiceTable.vue';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/format';
import { index as invoices } from '@/routes/invoices';
import { index, prices } from '@/routes/reseller';
import { index as customers } from '@/routes/reseller/customers';
import { index as services } from '@/routes/reseller/services';
import type { SoldServiceRow } from '@/types/service';

defineProps<{
    discount: number;
    counts: {
        customers: number;
        active: number;
        suspended: number;
        unpaid: number;
    };
    /** By currency. */
    credit: Record<string, number>;
    /** Active hosting; a year counts for a twelfth. */
    months: {
        currency: string;
        cost: number;
        sales: number;
        /** Hosting without a selling price. */
        unpriced: number;
    }[];
    latest: SoldServiceRow[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Reseller overview', href: index() }] },
});
</script>

<template>
    <Head title="Reseller overview" />

    <div
        class="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8"
    >
        <div class="flex flex-wrap items-start justify-between gap-x-4">
            <Heading
                title="Reseller overview"
                :description="`You get ${discount}% off every hosting plan`"
            />
            <Button as-child
                ><Link :href="customers()"
                    ><Users aria-hidden="true" /> My customers</Link
                ></Button
            >
        </div>

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <DashboardTile
                label="Customers"
                :count="counts.customers"
                :icon="Users"
                :href="customers()"
                tone="sky"
            />
            <DashboardTile
                label="Active hosting"
                :count="counts.active"
                :icon="HardDrive"
                :href="services({ query: { filter: 'active' } })"
                tone="emerald"
            />
            <DashboardTile
                label="Suspended"
                :count="counts.suspended"
                :icon="CirclePause"
                :href="services({ query: { filter: 'suspended' } })"
                tone="amber"
            />
            <DashboardTile
                label="Invoices to pay"
                :count="counts.unpaid"
                :icon="ReceiptText"
                :href="invoices()"
                tone="red"
            />
        </div>

        <div class="grid items-start gap-6 lg:grid-cols-2">
            <section
                class="rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-6"
            >
                <h2 class="mb-3 font-medium">Each month, without tax</h2>
                <p v-if="!months.length" class="text-muted-foreground">
                    No active hosting yet. Choose a customer and order hosting
                    for them.
                </p>
                <div
                    v-for="month in months"
                    :key="month.currency"
                    class="border-t py-3 last:pb-0 first-of-type:border-0 first-of-type:pt-0"
                >
                    <dl class="space-y-2 tabular-nums">
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted-foreground">
                                Your customers pay you
                            </dt>
                            <dd>
                                {{ formatMoney(month.sales, month.currency) }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted-foreground">You pay us</dt>
                            <dd>
                                {{ formatMoney(month.cost, month.currency) }}
                            </dd>
                        </div>
                        <div
                            v-if="!month.unpriced"
                            class="flex justify-between gap-4 font-semibold"
                        >
                            <dt>Left for you</dt>
                            <dd>
                                {{
                                    formatMoney(
                                        month.sales - month.cost,
                                        month.currency,
                                    )
                                }}
                            </dd>
                        </div>
                    </dl>
                    <p v-if="month.unpriced" class="mt-2 text-muted-foreground">
                        {{ month.unpriced }} without a selling price, so what is
                        left for you is not known.
                    </p>
                </div>
            </section>
            <section
                class="rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-6"
            >
                <h2 class="mb-1 font-medium">Credit</h2>
                <p class="text-xl font-semibold tabular-nums">
                    {{
                        Object.entries(credit)
                            .map(([code, amount]) => formatMoney(amount, code))
                            .join(', ') || 'None'
                    }}
                </p>
                <p class="mt-2 text-muted-foreground">
                    New hosting and renewals are paid from it when there is
                    enough, so the hosting starts at once. Ask us to add credit.
                </p>
                <Button class="mt-4" variant="outline" size="sm" as-child
                    ><Link :href="prices()">See my prices</Link></Button
                >
            </section>
        </div>

        <section class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <h2 class="border-b p-4 font-medium">Newest hosting</h2>
            <div class="overflow-x-auto">
                <SoldServiceTable :services="latest">
                    <template #empty>No hosting yet.</template>
                </SoldServiceTable>
            </div>
        </section>
    </div>
</template>
