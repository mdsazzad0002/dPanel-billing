<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { cycleLabels, formatMoney } from '@/lib/format';
import { edit as profile } from '@/routes/profile';
import { index } from '@/routes/reseller/customers';
import { create, store } from '@/routes/reseller/orders';

const props = defineProps<{
    customer: { id: number; name: string; email: string };
    currency: string;
    currencies: string[];
    /** Of the reseller, in this currency. */
    credit: number;
    plans: {
        id: number;
        name: string;
        description: string | null;
        prices: {
            cycle: string;
            retail: number;
            amount: number;
            setup_fee: number;
            tax_name: string | null;
            tax: number;
            /** To pay now, with setup and tax. */
            total: number;
        }[];
    }[];
    needs_details: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'My customers', href: index() }] },
});

const page = usePage();
const control =
    'h-9 w-full rounded-lg border border-input bg-card px-3 text-sm shadow-xs dark:bg-input/30';
const planId = ref(props.plans[0]?.id);
const cycle = ref(props.plans[0]?.prices[0]?.cycle ?? 'monthly');

const plan = computed(() =>
    props.plans.find((item) => item.id === planId.value),
);
const price = computed(() =>
    plan.value?.prices.find((item) => item.cycle === cycle.value),
);
// Not every plan has every cycle.
watch(plan, (chosen) => {
    if (chosen?.prices.length && !price.value) {
        cycle.value = chosen.prices[0].cycle;
    }
});

const choose = (event: Event) =>
    router.get(
        create.url(props.customer.id, {
            query: { currency: (event.target as HTMLSelectElement).value },
        }),
        {},
        { preserveScroll: true, preserveState: true, replace: true },
    );
</script>

<template>
    <Head :title="`Order hosting for ${customer.name}`" />

    <div
        class="mx-auto w-full max-w-5xl space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8"
    >
        <PageHeader
            title="Order hosting"
            :description="`For ${customer.name}, ${customer.email}`"
        />

        <div
            v-if="needs_details"
            class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-sm"
        >
            <p>
                The invoice goes to you, so we need your billing details first.
            </p>
            <Button size="sm" as-child
                ><Link :href="profile()">Fill them in</Link></Button
            >
        </div>
        <p
            v-else-if="!plans.length"
            class="rounded-2xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            There are no hosting plans for sale now.
        </p>
        <Form
            v-else
            v-bind="store.form(customer.id)"
            class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]"
            v-slot="{ errors, processing }"
        >
            <div
                class="grid gap-5 rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-6"
            >
                <div v-if="currencies.length > 1" class="grid gap-2">
                    <Label for="currency">Currency</Label>
                    <select
                        id="currency"
                        :class="control"
                        :value="currency"
                        @change="choose"
                    >
                        <option v-for="code in currencies" :key="code">
                            {{ code }}
                        </option>
                    </select>
                </div>
                <input type="hidden" name="currency" :value="currency" />
                <input type="hidden" name="total" :value="price?.total" />
                <div class="grid gap-2">
                    <Label for="plan">Plan</Label>
                    <select
                        id="plan"
                        v-model="planId"
                        name="plan"
                        :class="control"
                    >
                        <option
                            v-for="item in plans"
                            :key="item.id"
                            :value="item.id"
                        >
                            {{ item.name }}
                        </option>
                    </select>
                    <p v-if="plan?.description" class="text-muted-foreground">
                        {{ plan.description }}
                    </p>
                    <InputError :message="errors.plan" />
                </div>
                <div class="grid gap-2">
                    <Label for="cycle">Billing cycle</Label>
                    <select
                        id="cycle"
                        v-model="cycle"
                        name="cycle"
                        :class="control"
                    >
                        <option
                            v-for="item in plan?.prices"
                            :key="item.cycle"
                            :value="item.cycle"
                        >
                            {{ cycleLabels[item.cycle] }},
                            {{ formatMoney(item.amount, currency) }}
                        </option>
                    </select>
                    <InputError :message="errors.cycle" />
                </div>
                <div class="grid gap-2">
                    <Label for="resale"
                        >Your selling price in {{ currency }} (optional)</Label
                    >
                    <Input
                        id="resale"
                        name="resale"
                        inputmode="decimal"
                        autocomplete="off"
                    />
                    <p class="text-muted-foreground">
                        Each cycle. {{ customer.name }} sees this price, never
                        what you pay<template v-if="price"
                            >. The shop asks
                            {{ formatMoney(price.retail, currency) }}</template
                        >.
                    </p>
                    <InputError :message="errors.resale" />
                </div>
            </div>

            <aside
                class="rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-6"
            >
                <h2 class="mb-4 font-medium">You pay</h2>
                <dl v-if="price" class="space-y-2 tabular-nums">
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted-foreground">
                            {{ plan?.name }}, {{ cycleLabels[price.cycle] }}
                        </dt>
                        <dd>{{ formatMoney(price.amount, currency) }}</dd>
                    </div>
                    <div
                        v-if="price.setup_fee"
                        class="flex justify-between gap-4"
                    >
                        <dt class="text-muted-foreground">Setup, once</dt>
                        <dd>{{ formatMoney(price.setup_fee, currency) }}</dd>
                    </div>
                    <div v-if="price.tax" class="flex justify-between gap-4">
                        <dt class="text-muted-foreground">
                            {{ price.tax_name }}
                        </dt>
                        <dd>{{ formatMoney(price.tax, currency) }}</dd>
                    </div>
                    <div
                        class="flex justify-between gap-4 border-t pt-3 text-base font-semibold"
                    >
                        <dt>Total</dt>
                        <dd>{{ formatMoney(price.total, currency) }}</dd>
                    </div>
                </dl>
                <InputError
                    class="mt-3"
                    role="alert"
                    :message="
                        page.props.errors.order ??
                        errors.total ??
                        errors.currency
                    "
                />
                <Button
                    type="submit"
                    class="mt-5 w-full"
                    :disabled="processing || !price"
                >
                    <Spinner v-if="processing" />
                    {{
                        price && credit >= price.total
                            ? 'Order and pay from credit'
                            : 'Order and pay'
                    }}
                </Button>
                <p class="mt-3 text-muted-foreground">
                    Your credit: {{ formatMoney(credit, currency) }}.
                    {{
                        price && credit >= price.total
                            ? 'The hosting is set up at once.'
                            : 'You get an invoice; the hosting is set up when it is paid.'
                    }}
                </p>
            </aside>
        </Form>
    </div>
</template>
