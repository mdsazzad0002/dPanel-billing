<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { computed, ref } from 'vue';
import BillingFields from '@/components/BillingFields.vue';
import GiftFields from '@/components/GiftFields.vue';
import InputError from '@/components/InputError.vue';
import OrderSteps from '@/components/OrderSteps.vue';
import QuoteRows from '@/components/QuoteRows.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { lineText } from '@/lib/cart';
import { formatMoney } from '@/lib/format';
import { checkout, index, place } from '@/routes/cart';
import type { CartLine, CartQuote } from '@/types/order';

const props = defineProps<{
    lines: CartLine[];
    currency: string;
    coupon: string | null;
    coupon_error: string | null;
    /** A coupon is only for hosting. */
    has_hosting: boolean;
    quote: CartQuote;
    /** The customer has one of this type already. */
    held_type: string | null;
    /** Ours; empty when there are none. */
    nameservers: string[];
    profile: Record<string, string | null> | null;
    countries: string[];
}>();

const page = usePage();
const domains = computed(() =>
    props.lines.filter((line) => line.type === 'domain'),
);
const transfers = computed(() =>
    domains.value.filter(
        (line) => line.type === 'domain' && line.action === 'transfer',
    ),
);
// Other nameservers can take the website of a transfer offline, so then nothing is chosen for them.
const isOwn = ref(!props.nameservers.length || transfers.value.length > 0);
const couponInput = ref(props.coupon ?? '');
// The tax depends on it.
const country = ref(props.profile?.country ?? '');

// The server does the sums. What is filled in below stays.
function reload(changes: { coupon?: string; country?: string }): void {
    country.value = changes.country ?? country.value;
    router.get(
        checkout().url,
        {
            currency: props.currency,
            coupon: changes.coupon ?? props.coupon ?? '',
            country: country.value,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
</script>

<template>
    <Head title="Checkout" />

    <div class="mx-auto w-full max-w-6xl px-4 py-8 sm:px-6 sm:py-12">
        <Link
            :href="index()"
            class="inline-flex items-center gap-1.5 rounded-md text-sm text-muted-foreground outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
            ><ArrowLeft class="size-4" aria-hidden="true" /> Your cart</Link
        >
        <h1 class="mt-4 text-3xl font-semibold tracking-tight">Checkout</h1>
        <OrderSteps class="mt-6" :current="1" />

        <Form
            v-bind="place.form()"
            class="mt-8 grid grid-cols-[minmax(0,1fr)] items-start gap-6 lg:grid-cols-[minmax(0,1fr)_23rem] lg:gap-8"
            :options="{ preserveScroll: true }"
            v-slot="{ errors, processing }"
        >
            <input type="hidden" name="currency" :value="currency" />
            <input type="hidden" name="coupon" :value="coupon ?? ''" />
            <input type="hidden" name="total" :value="quote.total" />
            <input
                v-if="domains.length"
                type="hidden"
                name="own_nameservers"
                :value="isOwn ? '1' : '0'"
            />

            <div class="space-y-6">
                <section
                    v-if="transfers.length"
                    class="rounded-2xl border bg-card p-5 shadow-sm sm:p-6"
                >
                    <h2 class="text-lg font-medium">Transfer codes</h2>
                    <p
                        class="mt-1 mb-5 text-sm text-pretty text-muted-foreground"
                    >
                        Unlock each domain at its current registrar and ask them
                        for the code. It is also called auth code or EPP code.
                    </p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div
                            v-for="line in transfers"
                            :key="line.id"
                            class="grid content-start gap-2"
                        >
                            <Label
                                :for="`code_${line.id}`"
                                class="wrap-anywhere"
                                >{{ line.title }}</Label
                            >
                            <Input
                                :id="`code_${line.id}`"
                                :name="`auth_codes[${line.id}]`"
                                required
                                maxlength="255"
                                autocomplete="off"
                                autocapitalize="none"
                                spellcheck="false"
                                class="font-mono"
                            />
                            <InputError
                                :message="
                                    (
                                        errors as Record<
                                            string,
                                            string | undefined
                                        >
                                    )[`auth_codes.${line.id}`]
                                "
                            />
                        </div>
                    </div>
                </section>

                <fieldset
                    v-if="domains.length"
                    class="rounded-2xl border bg-card p-5 shadow-sm sm:p-6"
                >
                    <legend class="float-left mb-1 w-full text-lg font-medium">
                        Nameservers
                    </legend>
                    <p
                        class="clear-both mb-5 text-sm text-pretty text-muted-foreground"
                    >
                        {{
                            transfers.length
                                ? 'For all domains of this order. To keep the website and email of a transferred domain working, give the ones it uses now.'
                                : 'They tell the internet where the website and email of your domains are.'
                        }}
                    </p>
                    <div
                        v-if="nameservers.length"
                        class="mb-5 grid gap-3 sm:grid-cols-2"
                    >
                        <label
                            v-for="own in [false, true]"
                            :key="String(own)"
                            class="flex cursor-pointer items-start gap-3 rounded-2xl border bg-card p-4 text-sm shadow-sm transition-colors hover:bg-muted/50 has-checked:border-primary has-checked:bg-primary/5 has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
                        >
                            <input
                                v-model="isOwn"
                                type="radio"
                                class="mt-0.5 size-4 shrink-0 accent-primary outline-none"
                                :value="own"
                            />
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium">{{
                                    own ? 'Other nameservers' : 'Ours'
                                }}</span>
                                <span
                                    class="block text-xs break-all text-muted-foreground"
                                    >{{
                                        own
                                            ? 'You type them yourself'
                                            : nameservers.join(', ')
                                    }}</span
                                >
                            </span>
                        </label>
                    </div>
                    <div v-if="isOwn" class="grid gap-4 sm:grid-cols-2">
                        <div
                            v-for="number in 4"
                            :key="number"
                            class="grid content-start gap-2"
                        >
                            <Label :for="`nameserver_${number}`"
                                >Nameserver {{ number
                                }}{{ number > 2 ? ' (optional)' : '' }}</Label
                            >
                            <Input
                                :id="`nameserver_${number}`"
                                name="nameservers[]"
                                :required="number <= 2"
                                maxlength="253"
                                autocomplete="off"
                                autocapitalize="none"
                                spellcheck="false"
                            />
                        </div>
                    </div>
                    <InputError class="mt-3" :message="errors.nameservers" />
                </fieldset>

                <GiftFields
                    v-if="!domains.length"
                    :errors="errors"
                    :held-type="held_type"
                />

                <fieldset
                    class="rounded-2xl border bg-card p-5 shadow-sm sm:p-6"
                >
                    <legend class="float-left mb-1 w-full text-lg font-medium">
                        {{
                            domains.length
                                ? 'Owner and billing details'
                                : 'Billing details'
                        }}
                    </legend>
                    <p
                        class="clear-both mb-5 text-sm text-pretty break-words text-muted-foreground"
                    >
                        The invoice is for {{ page.props.auth.user.name }},
                        {{ page.props.auth.user.email }}.
                        <template v-if="domains.length">
                            We send the name, email address and the details
                            below to the registrar, as the owner of the domains,
                            so they must be correct.
                        </template>
                    </p>
                    <BillingFields
                        :profile="profile"
                        :countries="countries"
                        :errors="errors"
                        :for-domain="domains.length > 0"
                        @country="reload({ country: $event })"
                    />
                </fieldset>
            </div>

            <aside
                class="space-y-5 rounded-2xl border bg-card p-5 text-sm shadow-sm sm:p-6 lg:sticky lg:top-24"
            >
                <h2 class="text-lg font-medium">Your order</h2>
                <dl
                    class="grid grid-cols-[minmax(0,1fr)_auto] gap-y-3 tabular-nums [&_dd]:pl-4 [&_dd]:text-right"
                >
                    <template v-for="line in lines" :key="line.id">
                        <dt class="wrap-anywhere">
                            {{ line.title }}
                            <span class="block text-xs text-muted-foreground">{{
                                lineText(line)
                            }}</span>
                        </dt>
                        <dd>{{ formatMoney(line.amount, currency) }}</dd>
                    </template>
                    <QuoteRows
                        :quote="quote"
                        :currency="currency"
                        :coupon="coupon"
                    />
                </dl>

                <div v-if="has_hosting" class="grid gap-2">
                    <Label for="coupon_input">Coupon</Label>
                    <div class="flex gap-2">
                        <Input
                            id="coupon_input"
                            v-model="couponInput"
                            maxlength="40"
                            @keydown.enter.prevent="
                                reload({ coupon: couponInput })
                            "
                        />
                        <Button
                            type="button"
                            variant="outline"
                            @click="reload({ coupon: couponInput })"
                            >Apply</Button
                        >
                    </div>
                    <InputError :message="coupon_error ?? undefined" />
                    <p
                        v-if="domains.length"
                        class="text-xs text-muted-foreground"
                    >
                        Coupons are for hosting, not for domains.
                    </p>
                </div>

                <p v-if="domains.length" class="text-xs text-muted-foreground">
                    Check the spelling of the domains. A registration cannot be
                    undone.
                </p>
                <InputError
                    role="alert"
                    :message="errors.order ?? errors.total ?? errors.currency"
                />
                <Button
                    type="submit"
                    size="lg"
                    class="w-full"
                    :disabled="processing"
                    >Place order</Button
                >
                <p class="text-center text-xs text-muted-foreground">
                    <template v-if="!domains.length"
                        >You do not need a domain to order: add one at any
                        time.</template
                    >
                    You choose how to pay on the next page.
                </p>
            </aside>
        </Form>
    </div>
</template>
