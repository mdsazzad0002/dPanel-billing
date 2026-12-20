<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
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
        type: string;
        prices: {
            cycle: string;
            retail: number;
            amount: number;
            setup_fee: number;
        }[];
    }[];
    /** `rate` is in hundredths of a percent; `step` is what the currency is rounded to. */
    tax: { name: string | null; rate: number; step: number };
    /** Packages in one order. */
    most: number;
    /** One package of each type; null when there is no such rule. */
    held_types: string[] | null;
    needs_details: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'My customers', href: index() }] },
});

const control =
    'h-9 w-full rounded-lg border border-input bg-card px-3 text-sm shadow-xs dark:bg-input/30';

const isHeld = (plan: { type: string }) =>
    props.held_types?.includes(plan.type) ?? false;
const first = props.plans.find((plan) => !isHeld(plan));

type Item = { plan: number; cycle: string; resale: string };
const form = useForm({
    items: [
        {
            plan: first?.id ?? 0,
            cycle: first?.prices[0]?.cycle ?? 'monthly',
            resale: '',
        },
    ] as Item[],
});
const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

const planOf = (item: Item) =>
    props.plans.find((plan) => plan.id === item.plan);
const priceOf = (item: Item) =>
    planOf(item)?.prices.find((price) => price.cycle === item.cycle);
// Not every plan has every cycle.
const fixCycle = (item: Item) => {
    if (!priceOf(item)) {
        item.cycle = planOf(item)?.prices[0]?.cycle ?? item.cycle;
    }
};
/** Cannot be chosen in this row. */
const isTaken = (plan: { type: string }, item?: Item) =>
    props.held_types !== null &&
    (isHeld(plan) ||
        form.items.some(
            (other) => other !== item && planOf(other)?.type === plan.type,
        ));
const next = computed(() => props.plans.find((plan) => !isTaken(plan)));
const add = () => {
    const last = form.items.at(-1) as Item;
    const plan = isTaken(planOf(last) ?? { type: '' })
        ? next.value
        : planOf(last);

    if (plan) {
        const item = { plan: plan.id, cycle: last.cycle, resale: '' };
        fixCycle(item);
        form.items.push(item);
    }
};
const remove = (position: number) => {
    form.items.splice(position, 1);
    form.clearErrors();
};

const isComplete = computed(() => form.items.every((item) => priceOf(item)));
/** As `Quote` on the server, which refuses another total. */
const sum = computed(() => {
    const subtotal = form.items.reduce((total, item) => {
        const price = priceOf(item);

        return total + (price ? price.amount + price.setup_fee : 0);
    }, 0);
    const { rate, step } = props.tax;
    const tax =
        Math.round(Math.floor((subtotal * rate + 5000) / 10000) / step) * step;

    return { tax, total: subtotal + tax };
});
const isCovered = computed(() => props.credit >= sum.value.total);

const submit = () =>
    form
        .transform((data) => ({
            ...data,
            currency: props.currency,
            total: sum.value.total,
        }))
        .post(store.url(props.customer.id), { preserveScroll: true });

const choose = (event: Event) =>
    router.get(
        create.url(props.customer.id, {
            query: { currency: (event.target as HTMLSelectElement).value },
        }),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            replace: true,
            // The plans can have other cycles in it.
            onSuccess: () => form.items.forEach(fixCycle),
        },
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
        <p
            v-else-if="!first"
            class="rounded-2xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            {{ customer.name }} has one package of every type already. Upgrade
            one of them instead.
        </p>
        <form
            v-else
            class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]"
            @submit.prevent="submit"
        >
            <div class="grid gap-4">
                <div v-if="currencies.length > 1" class="grid gap-2 text-sm">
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
                <fieldset
                    v-for="(item, position) in form.items"
                    :key="position"
                    class="grid gap-4 rounded-2xl border bg-card p-4 text-sm shadow-sm sm:grid-cols-2 sm:p-6"
                >
                    <legend class="sr-only">Package {{ position + 1 }}</legend>
                    <div
                        v-if="form.items.length > 1"
                        class="flex items-center justify-between gap-4 sm:col-span-2"
                    >
                        <span class="font-medium" aria-hidden="true"
                            >Package {{ position + 1 }}</span
                        >
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            :aria-label="`Remove package ${position + 1}`"
                            @click="remove(position)"
                            ><Trash2 aria-hidden="true" /> Remove</Button
                        >
                    </div>
                    <div class="grid content-start gap-2">
                        <Label :for="`plan-${position}`">Plan</Label>
                        <select
                            :id="`plan-${position}`"
                            v-model="item.plan"
                            :class="control"
                            @change="fixCycle(item)"
                        >
                            <option
                                v-for="plan in plans"
                                :key="plan.id"
                                :value="plan.id"
                                :disabled="isTaken(plan, item)"
                            >
                                {{ plan.name }}
                            </option>
                        </select>
                        <InputError
                            :message="errors[`items.${position}.plan`]"
                        />
                    </div>
                    <div class="grid content-start gap-2">
                        <Label :for="`cycle-${position}`">Billing cycle</Label>
                        <select
                            :id="`cycle-${position}`"
                            v-model="item.cycle"
                            :class="control"
                        >
                            <option
                                v-for="price in planOf(item)?.prices"
                                :key="price.cycle"
                                :value="price.cycle"
                            >
                                {{ cycleLabels[price.cycle] }},
                                {{ formatMoney(price.amount, currency) }}
                            </option>
                        </select>
                        <InputError
                            :message="errors[`items.${position}.cycle`]"
                        />
                    </div>
                    <div class="grid gap-2 sm:col-span-2">
                        <Label :for="`resale-${position}`"
                            >Your selling price in
                            {{ currency }} (optional)</Label
                        >
                        <Input
                            :id="`resale-${position}`"
                            v-model="item.resale"
                            inputmode="decimal"
                            autocomplete="off"
                        />
                        <p class="text-muted-foreground">
                            Each cycle. {{ customer.name }} sees this price,
                            never what you pay<template v-if="priceOf(item)"
                                >. The shop asks
                                {{
                                    formatMoney(
                                        priceOf(item)?.retail ?? 0,
                                        currency,
                                    )
                                }}</template
                            >.
                        </p>
                        <InputError
                            :message="errors[`items.${position}.resale`]"
                        />
                    </div>
                </fieldset>
                <Button
                    v-if="form.items.length < most && next"
                    type="button"
                    variant="outline"
                    class="justify-self-start"
                    @click="add"
                    ><Plus aria-hidden="true" /> Add another package</Button
                >
                <p
                    v-if="held_types !== null"
                    class="text-sm text-muted-foreground"
                >
                    One person can have one package of each type.
                    <template v-if="held_types.length"
                        >{{ customer.name }} has
                        {{ held_types.join(', ') }} already.</template
                    >
                </p>
            </div>

            <aside
                class="rounded-2xl border bg-card p-4 text-sm shadow-sm sm:p-6"
            >
                <h2 class="mb-4 font-medium">You pay</h2>
                <dl class="space-y-2 tabular-nums">
                    <template
                        v-for="(item, position) in form.items"
                        :key="position"
                    >
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted-foreground">
                                {{ planOf(item)?.name }},
                                {{ cycleLabels[item.cycle] }}
                            </dt>
                            <dd>
                                {{
                                    formatMoney(
                                        priceOf(item)?.amount ?? 0,
                                        currency,
                                    )
                                }}
                            </dd>
                        </div>
                        <div
                            v-if="priceOf(item)?.setup_fee"
                            class="flex justify-between gap-4"
                        >
                            <dt class="text-muted-foreground">Setup, once</dt>
                            <dd>
                                {{
                                    formatMoney(
                                        priceOf(item)?.setup_fee ?? 0,
                                        currency,
                                    )
                                }}
                            </dd>
                        </div>
                    </template>
                    <div v-if="sum.tax" class="flex justify-between gap-4">
                        <dt class="text-muted-foreground">{{ tax.name }}</dt>
                        <dd>{{ formatMoney(sum.tax, currency) }}</dd>
                    </div>
                    <div
                        class="flex justify-between gap-4 border-t pt-3 text-base font-semibold"
                    >
                        <dt>Total</dt>
                        <dd>{{ formatMoney(sum.total, currency) }}</dd>
                    </div>
                </dl>
                <InputError
                    class="mt-3"
                    role="alert"
                    :message="
                        errors.order ??
                        errors.items ??
                        errors.total ??
                        errors.currency
                    "
                />
                <Button
                    type="submit"
                    class="mt-5 w-full"
                    :disabled="form.processing || !isComplete"
                >
                    <Spinner v-if="form.processing" />
                    {{
                        isCovered
                            ? 'Order and pay from credit'
                            : 'Order and pay'
                    }}
                </Button>
                <p class="mt-3 text-muted-foreground">
                    Your credit: {{ formatMoney(credit, currency) }}.
                    {{
                        isCovered
                            ? 'The hosting is set up at once.'
                            : 'You get an invoice; the hosting is set up when it is paid.'
                    }}
                </p>
            </aside>
        </form>
    </div>
</template>
