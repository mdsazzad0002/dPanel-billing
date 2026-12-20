<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowRight, Globe, Server, ShoppingCart, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import QuoteRows from '@/components/QuoteRows.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { lineText, yearsText } from '@/lib/cart';
import { cycleLabels, formatMoney } from '@/lib/format';
import { home } from '@/routes';
import { checkout, destroy, index, update } from '@/routes/cart';
import { search } from '@/routes/domains';
import type { CartLine, CartQuote } from '@/types/order';

defineProps<{
    lines: CartLine[];
    /** Was in it, and is not sold any more. */
    gone: string[];
    currency: string;
    currencies: string[];
    quote: CartQuote;
}>();

const page = usePage();
const isBusy = ref(false);
const errors = computed(
    () => page.props.errors as Record<string, string | undefined>,
);

const options = {
    preserveScroll: true,
    onStart: () => (isBusy.value = true),
    onFinish: () => (isBusy.value = false),
};

/** The server does the sums. */
function change(line: CartLine, values: Record<string, string | number>): void {
    router.put(update(line.id).url, values, options);
}

const valueOf = (event: Event) =>
    (event.target as HTMLInputElement | HTMLSelectElement).value;

const selectLook =
    'h-9 w-full rounded-lg border border-input bg-card px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30';
</script>

<template>
    <Head title="Your cart" />

    <div class="mx-auto w-full max-w-6xl px-4 py-8 sm:px-6 sm:py-12">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h1 class="text-3xl font-semibold tracking-tight">Your cart</h1>
            <div
                v-if="lines.length && currencies.length > 1"
                class="flex gap-1 rounded-xl border bg-muted/50 p-1"
                role="group"
                aria-label="Currency"
            >
                <Button
                    v-for="item in currencies"
                    :key="item"
                    size="sm"
                    :variant="item === currency ? 'default' : 'ghost'"
                    as-child
                >
                    <Link
                        :href="index({ query: { currency: item } })"
                        :aria-current="item === currency ? 'true' : undefined"
                        preserve-scroll
                        >{{ item }}</Link
                    >
                </Button>
            </div>
        </div>

        <p
            v-if="gone.length"
            role="status"
            class="mt-6 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-800 dark:text-amber-300"
        >
            Not sold any more, so we took it out: {{ gone.join(', ') }}.
        </p>

        <div
            v-if="!lines.length"
            class="mt-8 flex flex-col items-center rounded-2xl border bg-card px-6 py-14 text-center shadow-sm"
        >
            <span
                class="flex size-14 items-center justify-center rounded-2xl bg-primary/10 text-primary"
            >
                <ShoppingCart class="size-7" aria-hidden="true" />
            </span>
            <h2 class="mt-4 text-lg font-medium">Your cart is empty</h2>
            <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                Add hosting and domains, and pay for them together.
            </p>
            <div class="mt-6 flex flex-wrap justify-center gap-3">
                <Button as-child>
                    <Link :href="`${home.url()}#plans`">See the plans</Link>
                </Button>
                <Button
                    v-if="page.props.sells_domains"
                    variant="outline"
                    as-child
                >
                    <Link :href="search()">Find a domain</Link>
                </Button>
            </div>
        </div>

        <div
            v-else
            class="mt-8 grid grid-cols-[minmax(0,1fr)] items-start gap-6 lg:grid-cols-[minmax(0,1fr)_23rem] lg:gap-8"
        >
            <div>
                <ul
                    class="divide-y overflow-hidden rounded-2xl border bg-card shadow-sm"
                    aria-label="In your cart"
                >
                    <li
                        v-for="line in lines"
                        :key="line.id"
                        class="space-y-4 p-4 sm:p-6"
                    >
                        <div class="flex items-start gap-4">
                            <span
                                class="hidden size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary sm:flex"
                            >
                                <component
                                    :is="
                                        line.type === 'domain' ? Globe : Server
                                    "
                                    class="size-5"
                                    aria-hidden="true"
                                />
                            </span>
                            <div class="min-w-0 flex-1">
                                <h2 class="font-semibold wrap-anywhere">
                                    {{ line.title }}
                                </h2>
                                <p class="text-sm text-muted-foreground">
                                    {{ lineText(line) }}
                                </p>
                            </div>
                            <div class="text-right tabular-nums">
                                <p class="font-semibold">
                                    {{ formatMoney(line.amount, currency) }}
                                </p>
                                <p
                                    v-if="
                                        line.type === 'hosting' &&
                                        line.setup_fee
                                    "
                                    class="text-xs text-muted-foreground"
                                >
                                    with
                                    {{ formatMoney(line.setup_fee, currency) }}
                                    setup
                                </p>
                                <p
                                    v-if="line.type === 'domain'"
                                    class="text-xs text-muted-foreground"
                                >
                                    Renewal
                                    {{
                                        formatMoney(line.renew_price, currency)
                                    }}
                                </p>
                            </div>
                        </div>
                        <div
                            class="flex flex-wrap items-end gap-3 sm:pl-14"
                            :class="{ 'opacity-60': isBusy }"
                        >
                            <template v-if="line.type === 'hosting'">
                                <label
                                    class="grid min-w-40 flex-1 gap-1 text-xs font-medium"
                                    >How often you pay
                                    <select
                                        :class="selectLook"
                                        :value="line.cycle"
                                        :disabled="isBusy"
                                        @change="
                                            change(line, {
                                                cycle: valueOf($event),
                                            })
                                        "
                                    >
                                        <option
                                            v-for="price in line.prices"
                                            :key="price.cycle"
                                            :value="price.cycle"
                                        >
                                            {{ cycleLabels[price.cycle] }},
                                            {{
                                                formatMoney(
                                                    price.amount,
                                                    currency,
                                                )
                                            }}
                                        </option>
                                    </select>
                                </label>
                                <template v-if="line.operating_systems">
                                    <label
                                        class="grid min-w-40 flex-1 gap-1 text-xs font-medium"
                                        >Operating system
                                        <select
                                            :class="selectLook"
                                            :value="line.os"
                                            :disabled="isBusy"
                                            @change="
                                                change(line, {
                                                    os: valueOf($event),
                                                })
                                            "
                                        >
                                            <option
                                                v-for="item in line.operating_systems"
                                                :key="item.key"
                                                :value="item.key"
                                            >
                                                {{ item.name }}
                                            </option>
                                        </select>
                                    </label>
                                    <label
                                        class="grid min-w-40 flex-1 gap-1 text-xs font-medium"
                                        >Server name (optional)
                                        <Input
                                            :default-value="line.hostname ?? ''"
                                            maxlength="63"
                                            placeholder="my-server"
                                            autocapitalize="none"
                                            spellcheck="false"
                                            @change="
                                                change(line, {
                                                    hostname: valueOf($event),
                                                })
                                            "
                                        />
                                    </label>
                                </template>
                            </template>
                            <label
                                v-else-if="line.max_years > 1"
                                class="grid min-w-40 flex-1 gap-1 text-xs font-medium sm:max-w-56"
                                >For how long
                                <select
                                    :class="selectLook"
                                    :value="line.years"
                                    :disabled="isBusy"
                                    @change="
                                        change(line, {
                                            years: Number(valueOf($event)),
                                        })
                                    "
                                >
                                    <option
                                        v-for="years in line.max_years"
                                        :key="years"
                                        :value="years"
                                    >
                                        {{ yearsText(years) }}
                                    </option>
                                </select>
                            </label>
                            <Button
                                type="button"
                                variant="ghost"
                                class="ml-auto text-muted-foreground"
                                :aria-label="`Remove ${line.title}`"
                                :disabled="isBusy"
                                @click="
                                    router.delete(destroy(line.id).url, options)
                                "
                                ><Trash2 aria-hidden="true" /> Remove</Button
                            >
                        </div>
                    </li>
                </ul>
                <InputError
                    class="mt-3"
                    :message="
                        errors.hostname ??
                        errors.cycle ??
                        errors.years ??
                        errors.os
                    "
                />
                <div class="mt-4 flex flex-wrap gap-2">
                    <Button variant="outline" as-child>
                        <Link :href="`${home.url()}#plans`">Add hosting</Link>
                    </Button>
                    <Button
                        v-if="page.props.sells_domains"
                        variant="outline"
                        as-child
                    >
                        <Link :href="search()">Add a domain</Link>
                    </Button>
                </div>
            </div>

            <aside
                class="space-y-5 rounded-2xl border bg-card p-5 text-sm shadow-sm sm:p-6 lg:sticky lg:top-24"
            >
                <h2 class="text-lg font-medium">Summary</h2>
                <dl
                    class="grid grid-cols-[minmax(0,1fr)_auto] gap-y-3 tabular-nums transition-opacity [&_dd]:pl-4 [&_dd]:text-right"
                    :class="{ 'opacity-50': isBusy }"
                >
                    <dt>
                        {{ lines.length }}
                        {{ lines.length === 1 ? 'item' : 'items' }}
                    </dt>
                    <dd>{{ formatMoney(quote.subtotal, currency) }}</dd>
                    <QuoteRows :quote="quote" :currency="currency" />
                </dl>
                <Button size="lg" class="w-full" as-child>
                    <Link :href="checkout()"
                        >Go to checkout <ArrowRight aria-hidden="true"
                    /></Link>
                </Button>
                <p
                    v-if="!page.props.auth.user"
                    class="text-center text-xs text-muted-foreground"
                >
                    You log in or sign up first. Your cart stays.
                </p>
            </aside>
        </div>
    </div>
</template>
