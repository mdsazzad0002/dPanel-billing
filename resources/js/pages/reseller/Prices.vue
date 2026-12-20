<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Label } from '@/components/ui/label';
import { cycleLabels, formatMoney, formatStorage } from '@/lib/format';
import { prices } from '@/routes/reseller';
import type { PackageLimits } from '@/types/plan';

defineProps<{
    discount: number;
    currency: string;
    currencies: string[];
    plans: {
        id: number;
        name: string;
        description: string | null;
        limits: PackageLimits;
        prices: {
            cycle: string;
            retail: number;
            amount: number;
            setup_fee: number;
        }[];
    }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'My prices', href: prices() }] },
});

const choose = (event: Event) =>
    router.get(
        prices.url({
            query: { currency: (event.target as HTMLSelectElement).value },
        }),
        {},
        { preserveScroll: true, replace: true },
    );
const limitLine = (limits: PackageLimits) =>
    [
        `${formatStorage(limits.storage_mb)} storage`,
        `${limits.websites} ${limits.websites === 1 ? 'website' : 'websites'}`,
        `${limits.databases} ${limits.databases === 1 ? 'database' : 'databases'}`,
        `${limits.mailboxes} ${limits.mailboxes === 1 ? 'mailbox' : 'mailboxes'}`,
    ].join(', ');
</script>

<template>
    <Head title="My prices" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <div class="flex flex-wrap items-start justify-between gap-x-4">
            <Heading
                title="My prices"
                :description="`The shop price with ${discount}% off, without tax`"
            />
            <div v-if="currencies.length > 1" class="mb-8 grid gap-2">
                <Label for="currency">Currency</Label>
                <select
                    id="currency"
                    class="h-9 rounded-lg border border-input bg-card px-3 text-sm shadow-xs dark:bg-input/30"
                    :value="currency"
                    @change="choose"
                >
                    <option v-for="code in currencies" :key="code">
                        {{ code }}
                    </option>
                </select>
            </div>
        </div>

        <p
            v-if="!plans.length"
            class="rounded-2xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            There are no hosting plans for sale now.
        </p>
        <ul v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <li
                v-for="plan in plans"
                :key="plan.id"
                class="min-w-0 rounded-2xl border bg-card p-5 text-sm shadow-sm"
            >
                <h2 class="text-base font-semibold break-words">
                    {{ plan.name }}
                </h2>
                <p class="mt-1 text-muted-foreground">
                    {{ limitLine(plan.limits) }}
                </p>
                <table class="mt-4 w-full text-left tabular-nums">
                    <thead class="text-xs text-muted-foreground">
                        <tr>
                            <th class="pb-2 font-medium">Cycle</th>
                            <th class="pb-2 text-right font-medium">Shop</th>
                            <th class="pb-2 text-right font-medium">You pay</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="price in plan.prices"
                            :key="price.cycle"
                            class="border-t align-top"
                        >
                            <td class="py-2">{{ cycleLabels[price.cycle] }}</td>
                            <td class="py-2 text-right text-muted-foreground">
                                {{ formatMoney(price.retail, currency) }}
                            </td>
                            <td class="py-2 text-right font-semibold">
                                {{ formatMoney(price.amount, currency) }}
                                <span
                                    v-if="price.setup_fee"
                                    class="block text-xs font-normal text-muted-foreground"
                                    >plus
                                    {{ formatMoney(price.setup_fee, currency) }}
                                    setup</span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </li>
        </ul>
    </div>
</template>
