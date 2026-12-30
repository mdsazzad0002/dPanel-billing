<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Check,
    CircleHelp,
    CreditCard,
    Globe,
    LayoutDashboard,
    LifeBuoy,
    LockKeyhole,
    Mail,
    MailCheck,
    MessageCircle,
    Package,
    Phone,
    Plus,
    Rocket,
    ShieldCheck,
    ShoppingCart,
    Smartphone,
    Sparkles,
    TrendingUp,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AuthLink from '@/components/AuthLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { categoryAnchor, categoryIcons } from '@/lib/categories';
import { openChat } from '@/lib/chatWidget';
import { cycleLabels, formatMoney, formatStorage } from '@/lib/format';
import { dashboard, home } from '@/routes';
import { show as checkout } from '@/routes/checkout';
import { search } from '@/routes/domains';
import { create as openTicket } from '@/routes/tickets';
import type { PackageLimits, PlanCategoryInfo, StorePlan } from '@/types/plan';

const props = defineProps<{
    plans: StorePlan[];
    currency: string;
    currencies: string[];
    cycles: { value: string; months: number }[];
    categories: PlanCategoryInfo[];
    sells_domains: boolean;
    endings: { tld: string; register: number }[];
    payment_methods: string[];
}>();

const page = usePage();

// Only the categories that have a plan for sale, in their own order.
const shelves = computed(() =>
    props.categories.filter((item) =>
        props.plans.some((plan) => plan.category === item.value),
    ),
);
const soldCycles = computed(() =>
    props.cycles.filter((cycle) =>
        props.plans.some((plan) => plan.prices[cycle.value]),
    ),
);
const chosen = ref<string | null>(null);
// The choice may not be sold in another currency; then the first one is.
const cycle = computed(
    () =>
        soldCycles.value.find((item) => item.value === chosen.value) ??
        soldCycles.value[0],
);

/** A plan that is not sold in the chosen cycle shows its first one instead. */
function priced(plan: StorePlan) {
    const sold =
        cycle.value && plan.prices[cycle.value.value]
            ? cycle.value
            : soldCycles.value.find((item) => plan.prices[item.value]);
    const price = sold && plan.prices[sold.value];

    if (!sold || !price) {
        return [];
    }

    return [
        {
            ...plan,
            price,
            cycle: sold,
            // Only when it is exact: a rounded price is not the price.
            monthly:
                sold.months > 1 && price.amount % sold.months === 0
                    ? price.amount / sold.months
                    : null,
        },
    ];
}

// Every category is a section of its own.
const sections = computed(() =>
    shelves.value.map((item) => ({
        ...item,
        plans: props.plans
            .filter((plan) => plan.category === item.value)
            .flatMap(priced),
    })),
);

/** The lowest monthly price of a category, when it is sold by the month. */
function fromPrice(category: string): number | null {
    const amounts = props.plans
        .filter((plan) => plan.category === category)
        .map((plan) => plan.prices.monthly?.amount)
        .filter((amount): amount is number => amount !== undefined);

    return amounts.length ? Math.min(...amounts) : null;
}

const count = (amount: number, one: string, many: string) =>
    `${amount} ${amount === 1 ? one : many}`;

function limitLines(limits: PackageLimits): string[] {
    if (limits.cpu_cores) {
        return [
            `${limits.cpu_cores} vCPU ${limits.cpu_cores === 1 ? 'core' : 'cores'}`,
            `${formatStorage(limits.memory_mb ?? 0)} RAM`,
            `${formatStorage(limits.storage_mb)} disk`,
            limits.bandwidth_gb
                ? `${limits.bandwidth_gb} GB traffic a month`
                : 'Unlimited traffic',
            'Your own IP address',
            'Full root access',
        ];
    }

    return [
        `${formatStorage(limits.storage_mb)} storage`,
        limits.bandwidth_gb
            ? `${limits.bandwidth_gb} GB bandwidth a month`
            : 'Unlimited bandwidth',
        limits.websites ? count(limits.websites, 'website', 'websites') : '',
        limits.databases
            ? count(limits.databases, 'database', 'databases')
            : '',
        limits.mailboxes ? count(limits.mailboxes, 'mailbox', 'mailboxes') : '',
    ].filter(Boolean);
}

/** Half of the headline is white, the other half has the brand colour. */
const headline = computed(() => {
    const words = (
        page.props.tagline || 'Fast, simple hosting for your website'
    ).split(/\s+/);
    const half = Math.ceil(words.length / 2);

    return [words.slice(0, half).join(' '), words.slice(half).join(' ')];
});

const balloons = [
    {
        left: '38%',
        top: '2%',
        look: 'size-32 bg-white text-2xl text-neutral-900',
    },
    {
        left: '8%',
        top: '12%',
        look: 'size-24 bg-sky-300 text-lg text-sky-950',
    },
    {
        left: '76%',
        top: '8%',
        look: 'size-24 bg-emerald-600 text-lg text-white',
    },
    {
        left: '26%',
        top: '38%',
        look: 'size-14 bg-orange-400 text-xs text-orange-950',
    },
    {
        left: '70%',
        top: '38%',
        look: 'size-18 bg-primary text-sm text-primary-foreground',
    },
];

const paymentText = computed(() =>
    props.payment_methods.length
        ? props.payment_methods.join(', ')
        : 'the payment methods shown at checkout',
);

const advantages = [
    {
        title: 'Fast to start',
        text: 'Pay online and your hosting is set up automatically. No waiting for a person.',
    },
    {
        title: 'Safe account',
        text: 'Protect your login with two-step verification.',
    },
    {
        title: 'Real support',
        text: 'Ask in the live chat or open a ticket. Our own team answers.',
    },
];

const features = computed(() => [
    {
        icon: LayoutDashboard,
        title: 'An easy control panel',
        text: 'Manage your websites, email accounts and databases from one clear panel.',
    },
    ...(props.sells_domains
        ? [
              {
                  icon: Globe,
                  title: 'Domains in the same place',
                  text: 'Register and renew your domain and change its DNS next to your hosting.',
              },
          ]
        : []),
    {
        icon: MailCheck,
        title: 'Clear invoices and reminders',
        text: 'Every invoice in your account, and an email before something is due.',
    },
    {
        icon: TrendingUp,
        title: 'Grow when you need to',
        text: 'Move to a bigger plan from your account whenever your site grows.',
    },
]);

const iconColors = [
    'bg-emerald-500/12 text-emerald-700 dark:text-emerald-400',
    'bg-violet-500/12 text-violet-700 dark:text-violet-400',
    'bg-orange-500/12 text-orange-700 dark:text-orange-400',
    'bg-sky-500/12 text-sky-700 dark:text-sky-400',
];

// They answer chats; they do not start one.
const isStaff = computed(
    () => (page.props.auth.user?.role ?? 'client') !== 'client',
);

const channels = computed(() => {
    const { phone, email } = page.props.support;

    return [
        {
            icon: LifeBuoy,
            title: 'Open a ticket',
            text: 'For anything that takes longer. You get an email when we answer.',
            href: openTicket.url(),
        },
        {
            icon: CircleHelp,
            title: 'Questions and answers',
            text: 'Plans, payment and getting started.',
            href: '#faq',
        },
        ...(phone
            ? [
                  {
                      icon: Phone,
                      title: 'Call us',
                      text: phone,
                      href: `tel:${phone.replace(/[^0-9+]/g, '')}`,
                  },
              ]
            : []),
        ...(email
            ? [
                  {
                      icon: Mail,
                      title: 'Send an email',
                      text: email,
                      href: `mailto:${email}`,
                  },
              ]
            : []),
    ];
});

const steps = [
    {
        icon: ShoppingCart,
        title: 'Choose a plan',
        text: 'Pick the plan and the billing period that fit your website.',
    },
    {
        icon: CreditCard,
        title: 'Pay online',
        text: 'Create your account and pay the first invoice securely.',
    },
    {
        icon: Sparkles,
        title: 'Start building',
        text: 'Your hosting is set up and waiting in your account.',
    },
];

const questions = computed(() => [
    {
        q: 'How soon is my hosting ready?',
        a: 'When you pay online, your hosting is set up automatically. A manual payment, such as a bank transfer, is checked by our team first; your hosting starts once it is confirmed.',
    },
    {
        q: 'Which payment methods can I use?',
        a: props.payment_methods.length
            ? `You can pay with ${paymentText.value}.${props.currencies.length > 1 ? ' The methods can differ by currency; checkout shows the ones you can use.' : ''}`
            : 'Checkout shows every payment method you can use.',
    },
    {
        q: 'Can I change to a bigger plan later?',
        a: 'Yes. Open your hosting in your account and choose a bigger plan. You only pay the difference for the days that are left in your billing period.',
    },
    {
        q: 'Where do I manage my hosting and invoices?',
        a: 'Everything is in your account: your hosting, domains, invoices and payments, and your login settings.',
    },
    ...(props.sells_domains
        ? [
              {
                  q: 'Can I buy a domain here too?',
                  a: 'Yes. Search for a name, see its yearly price and order it online.',
              },
          ]
        : []),
]);
</script>

<template>
    <Head title="Hosting plans" />

    <!-- Hero: one dark whole with the header. -->
    <section class="bg-hero relative isolate overflow-hidden text-white">
        <div
            class="mx-auto grid w-full store-width items-center gap-12 px-4 pt-14 pb-28 sm:px-6 sm:pt-20 sm:pb-36 lg:grid-cols-[1.15fr_1fr]"
        >
            <div>
                <h1
                    class="text-4xl font-extrabold tracking-tight text-balance break-words sm:text-5xl lg:text-6xl"
                >
                    {{ headline[0] }}
                    <span class="text-on-ink">{{ headline[1] }}</span>
                </h1>
                <p class="mt-5 max-w-xl text-lg text-pretty text-white/80">
                    Choose a plan, pay online and get your website online.
                    Hosting, domains and invoices, all in one account.
                </p>

                <div
                    v-if="sells_domains"
                    class="mt-8 max-w-xl rounded-2xl bg-card text-card-foreground shadow-lg ring-8 ring-white/15"
                >
                    <Form
                        v-bind="search.form()"
                        role="search"
                        class="flex items-center gap-2 p-3 pl-5"
                        v-slot="{ processing }"
                    >
                        <Globe
                            class="size-5 shrink-0 text-primary"
                            aria-hidden="true"
                        />
                        <Input
                            name="q"
                            type="search"
                            required
                            maxlength="255"
                            placeholder="yourname.com"
                            aria-label="Domain name"
                            autocapitalize="none"
                            autocomplete="off"
                            spellcheck="false"
                            class="h-12 min-w-0 border-0 bg-transparent px-1 text-base shadow-none focus-visible:ring-0 md:text-lg dark:bg-transparent"
                        />
                        <Button
                            type="submit"
                            size="lg"
                            class="h-12 rounded-xl px-6 text-base font-bold"
                            :disabled="processing"
                            >Search</Button
                        >
                    </Form>
                    <ul
                        v-if="endings.length"
                        class="flex flex-wrap justify-between gap-x-6 gap-y-3 border-t px-5 py-4"
                    >
                        <li v-for="ending in endings" :key="ending.tld">
                            <p class="font-bold">.{{ ending.tld }}</p>
                            <p
                                class="text-sm text-muted-foreground tabular-nums"
                            >
                                {{ formatMoney(ending.register, currency) }}
                            </p>
                        </li>
                    </ul>
                </div>

                <div class="mt-8 flex flex-wrap gap-3">
                    <Button
                        size="lg"
                        class="h-13 rounded-xl px-7 text-base font-bold"
                        as-child
                    >
                        <a href="#plans">See the plans</a>
                    </Button>
                    <Button
                        size="lg"
                        variant="outline"
                        class="h-13 rounded-xl border-2 border-white bg-transparent px-7 text-base font-bold text-white hover:bg-white/10 hover:text-white dark:border-white dark:bg-transparent dark:hover:bg-white/10"
                        as-child
                    >
                        <a href="#features">Why {{ page.props.name }}</a>
                    </Button>
                </div>
            </div>

            <!-- Servers with the endings we sell above them. Only for the eye. -->
            <div class="relative hidden h-[28rem] lg:block" aria-hidden="true">
                <div
                    v-for="(ending, index) in endings.slice(0, balloons.length)"
                    :key="ending.tld"
                    class="absolute flex flex-col items-center motion-safe:animate-[float_6s_ease-in-out_infinite]"
                    :style="{
                        left: balloons[index].left,
                        top: balloons[index].top,
                        animationDelay: `${index * -1.3}s`,
                    }"
                >
                    <span
                        class="flex items-center justify-center rounded-full font-extrabold shadow-lg"
                        :class="balloons[index].look"
                        >.{{ ending.tld }}</span
                    >
                    <span class="h-10 w-px bg-white/40" />
                </div>
                <div
                    class="absolute right-2 bottom-0 left-10 flex items-end gap-4"
                >
                    <div
                        v-for="(units, rack) in [4, 6, 5]"
                        :key="rack"
                        class="flex-1 space-y-2 rounded-2xl border border-white/15 bg-white/10 p-3 shadow-lg backdrop-blur-sm"
                    >
                        <div
                            v-for="n in units"
                            :key="n"
                            class="flex h-7 items-center gap-1.5 rounded-lg bg-[var(--ink)] px-2.5"
                        >
                            <span
                                class="size-1.5 rounded-full bg-emerald-400 motion-safe:animate-pulse"
                                :style="{
                                    animationDelay: `${(n + rack) * 0.4}s`,
                                }"
                            />
                            <span class="size-1.5 rounded-full bg-white/30" />
                            <span
                                class="ml-auto h-1.5 w-8 rounded-full bg-white/20"
                            />
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- Clouds into the page. -->
        <svg
            class="absolute inset-x-0 -bottom-px -z-10 h-20 w-full sm:h-28"
            viewBox="0 0 1440 120"
            preserveAspectRatio="none"
        >
            <path
                class="fill-primary/40"
                d="M0 74c60-34 130-30 180-4 50-44 150-44 210-4 70-40 170-34 220 8 60-34 150-30 200 2 60-46 170-44 230-2 60-34 140-32 190 2 60-26 140-24 210 8v36H0Z"
            />
            <path
                class="fill-background"
                d="M0 96c50-26 110-22 160-2 60-30 140-28 190 2 60-28 150-26 200 4 60-28 140-24 190 0 60-32 150-30 210 0 60-26 130-24 190 2 60-28 140-28 190-2 60-20 110-16 110-8v28H0Z"
            />
        </svg>
    </section>

    <!-- Categories -->
    <section
        v-if="shelves.length > 1"
        class="mx-auto w-full store-width px-4 pt-16 sm:px-6 sm:pt-20"
        aria-labelledby="categories-title"
    >
        <div class="mx-auto max-w-2xl text-center">
            <p
                class="text-sm font-semibold tracking-wider text-primary uppercase"
            >
                Hosting for every need
            </p>
            <h2
                id="categories-title"
                class="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl"
            >
                What are you building?
            </h2>
        </div>
        <ul class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="item in shelves" :key="item.value">
                <a
                    :href="`#${categoryAnchor(item.value)}`"
                    class="group flex h-full w-full flex-col rounded-2xl border bg-card p-6 text-left shadow-sm transition duration-300 outline-none hover:-translate-y-1 hover:border-primary/40 hover:shadow-lg focus-visible:ring-4 focus-visible:ring-ring/20"
                >
                    <span
                        class="flex size-12 items-center justify-center rounded-2xl bg-primary/10 text-primary transition group-hover:bg-primary group-hover:text-primary-foreground"
                    >
                        <component
                            :is="categoryIcons[item.value]"
                            class="size-6"
                            aria-hidden="true"
                        />
                    </span>
                    <span class="mt-5 text-lg font-bold">{{ item.label }}</span>
                    <span class="mt-1 text-sm text-muted-foreground">{{
                        item.description
                    }}</span>
                    <span
                        class="mt-6 flex items-center justify-between border-t pt-4 text-sm"
                    >
                        <span
                            v-if="fromPrice(item.value) !== null"
                            class="text-muted-foreground"
                            >From
                            <span
                                class="font-bold text-foreground tabular-nums"
                                >{{
                                    formatMoney(
                                        fromPrice(item.value)!,
                                        currency,
                                    )
                                }}</span
                            >
                            / month</span
                        >
                        <span v-else class="text-muted-foreground"
                            >See the plans</span
                        >
                        <ArrowRight
                            class="size-4 text-primary transition-transform group-hover:translate-x-1"
                            aria-hidden="true"
                        />
                    </span>
                </a>
            </li>
        </ul>
    </section>

    <!-- Plans -->
    <section
        id="plans"
        class="mx-auto w-full store-width scroll-mt-20 px-4 py-16 sm:px-6 sm:py-20"
        aria-labelledby="plans-title"
    >
        <div class="mx-auto max-w-2xl text-center">
            <p
                class="text-sm font-semibold tracking-wider text-primary uppercase"
            >
                Pricing
            </p>
            <h2
                id="plans-title"
                class="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl"
            >
                Plans and prices
            </h2>
            <p class="mt-3 text-muted-foreground">
                Simple prices, no surprises. Pick how often you want to pay.
            </p>
        </div>

        <div
            v-if="!plans.length"
            class="mx-auto mt-10 flex max-w-md flex-col items-center rounded-3xl border bg-card px-6 py-12 text-center shadow-sm"
        >
            <span
                class="flex size-12 items-center justify-center rounded-xl bg-primary/10 text-primary"
            >
                <Package class="size-6" aria-hidden="true" />
            </span>
            <p class="mt-4 text-muted-foreground">
                No plans are for sale right now. Please come back later.
            </p>
        </div>

        <template v-else>
            <div
                class="mt-10 flex flex-col items-center gap-3 lg:flex-row lg:justify-center"
            >
                <div
                    v-if="soldCycles.length > 1"
                    class="flex flex-wrap justify-center gap-1 rounded-xl border bg-muted/50 p-1"
                    role="group"
                    aria-label="Billing cycle"
                >
                    <Button
                        v-for="item in soldCycles"
                        :key="item.value"
                        size="sm"
                        :variant="
                            item.value === cycle?.value ? 'default' : 'ghost'
                        "
                        :aria-pressed="item.value === cycle?.value"
                        @click="chosen = item.value"
                        >{{ cycleLabels[item.value] }}</Button
                    >
                </div>
                <div
                    v-if="currencies.length > 1"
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
                            :href="home({ query: { currency: item } })"
                            :aria-current="
                                item === currency ? 'true' : undefined
                            "
                            preserve-scroll
                            preserve-state
                            >{{ item }}</Link
                        >
                    </Button>
                </div>
            </div>

            <section
                v-for="section in sections"
                :id="categoryAnchor(section.value)"
                :key="section.value"
                class="mt-16 scroll-mt-24"
                :aria-labelledby="`${categoryAnchor(section.value)}-title`"
            >
                <div class="text-center">
                    <h3
                        :id="`${categoryAnchor(section.value)}-title`"
                        class="text-2xl font-bold tracking-tight sm:text-3xl"
                    >
                        {{ section.label }}
                    </h3>
                    <p class="mt-2 text-muted-foreground">
                        {{ section.description }}
                    </p>
                </div>
                <div
                    class="mt-8 flex flex-wrap items-stretch justify-center gap-6"
                >
                    <article
                        v-for="plan in section.plans"
                        :key="plan.id"
                        class="relative flex w-full max-w-md flex-col rounded-2xl border bg-card p-6 transition duration-300 hover:-translate-y-1 hover:shadow-lg motion-reduce:transition-none sm:w-[calc(50%-0.75rem)] lg:w-[calc((100%-3rem)/3)]"
                        :class="
                            plan.is_featured
                                ? 'border-2 border-primary shadow-[0_24px_48px_-24px_var(--primary)]'
                                : 'shadow-sm hover:border-primary/40'
                        "
                    >
                        <span
                            v-if="plan.is_featured"
                            class="absolute -top-4 left-1/2 -translate-x-1/2 rounded-full border-4 border-background bg-primary px-4 py-1 text-xs font-bold whitespace-nowrap text-primary-foreground"
                        >
                            Most popular
                        </span>
                        <h4 class="text-xl font-bold break-words">
                            {{ plan.name }}
                        </h4>
                        <p
                            v-if="plan.description"
                            class="mt-2 text-sm break-words text-muted-foreground"
                        >
                            {{ plan.description }}
                        </p>
                        <div class="mt-5 tabular-nums">
                            <p
                                class="flex flex-wrap items-baseline gap-x-1 text-primary"
                            >
                                <span
                                    class="text-4xl font-extrabold tracking-tight"
                                    >{{
                                        formatMoney(plan.price.amount, currency)
                                    }}</span
                                >
                                <span class="font-semibold"
                                    >/{{
                                        plan.cycle.months === 1
                                            ? 'month'
                                            : `${plan.cycle.months} months`
                                    }}</span
                                >
                            </p>
                        </div>
                        <Button
                            size="lg"
                            class="mt-5 h-12 w-full text-base font-bold"
                            :class="
                                plan.is_featured
                                    ? ''
                                    : 'border-2 border-primary bg-transparent text-primary hover:bg-primary hover:text-primary-foreground dark:border-primary dark:bg-transparent'
                            "
                            :variant="plan.is_featured ? 'default' : 'outline'"
                            as-child
                        >
                            <Link
                                :href="
                                    checkout(plan.id, {
                                        query: {
                                            currency,
                                            cycle: plan.cycle.value,
                                        },
                                    })
                                "
                                :aria-label="`Order ${plan.name}`"
                                >Order now</Link
                            >
                        </Button>
                        <dl class="mt-4 space-y-2 text-sm tabular-nums">
                            <div
                                v-if="plan.monthly"
                                class="flex justify-between gap-3"
                            >
                                <dt class="text-muted-foreground">A month</dt>
                                <dd class="font-bold">
                                    {{ formatMoney(plan.monthly, currency) }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-muted-foreground">
                                    Setup, once
                                </dt>
                                <dd class="font-bold">
                                    {{
                                        plan.price.setup_fee
                                            ? formatMoney(
                                                  plan.price.setup_fee,
                                                  currency,
                                              )
                                            : 'Free'
                                    }}
                                </dd>
                            </div>
                        </dl>
                        <ul class="mt-5 space-y-3 border-t pt-5 text-sm">
                            <li
                                v-for="line in [
                                    ...limitLines(plan.limits),
                                    ...plan.features,
                                ]"
                                :key="line"
                                class="flex gap-3"
                            >
                                <Check
                                    class="mt-0.5 size-4 shrink-0 text-primary"
                                    stroke-width="2.5"
                                    aria-hidden="true"
                                />
                                <span class="min-w-0 break-words">{{
                                    line
                                }}</span>
                            </li>
                        </ul>
                    </article>
                </div>
            </section>
        </template>
    </section>

    <!-- Features -->
    <section
        id="features"
        class="mx-auto w-full store-width scroll-mt-20 px-4 py-16 sm:px-6 sm:py-20"
        aria-labelledby="features-title"
    >
        <h2
            id="features-title"
            class="text-center text-3xl font-extrabold tracking-tight sm:text-4xl"
        >
            Why {{ page.props.name }}
        </h2>
        <ul class="mt-12 grid gap-5 md:grid-cols-3">
            <li
                v-for="(item, index) in advantages"
                :key="item.title"
                class="bg-tint flex flex-col overflow-hidden rounded-[2rem] border bg-card"
            >
                <div class="p-7 pb-0">
                    <h3 class="text-xl font-bold">{{ item.title }}</h3>
                    <p class="mt-2.5 text-muted-foreground">{{ item.text }}</p>
                </div>
                <!-- Small pictures, only for the eye. -->
                <div class="relative mt-auto h-48" aria-hidden="true">
                    <div
                        v-if="index === 0"
                        class="absolute inset-x-7 top-8 bottom-0 rounded-t-2xl border border-b-0 bg-background/80 p-4 shadow-md"
                    >
                        <div class="flex gap-1.5">
                            <span
                                v-for="n in 3"
                                :key="n"
                                class="size-2 rounded-full bg-primary/30"
                            />
                        </div>
                        <div
                            class="mt-4 flex items-center gap-3 rounded-xl bg-primary p-3 text-sm font-bold text-primary-foreground shadow-lg"
                        >
                            <Rocket class="size-5" /> Your website
                            <span
                                class="ml-auto flex items-center gap-1.5 rounded-full bg-white/20 px-2.5 py-1 text-xs"
                                ><Check class="size-3" stroke-width="3" />
                                Ready</span
                            >
                        </div>
                        <div
                            class="mt-4 h-2.5 w-3/4 rounded-full bg-primary/15"
                        />
                        <div
                            class="mt-2.5 h-2.5 w-1/2 rounded-full bg-primary/15"
                        />
                    </div>
                    <template v-else-if="index === 1">
                        <div
                            class="absolute -bottom-40 left-1/2 size-80 -translate-x-1/2 rounded-full bg-primary/10"
                        />
                        <div
                            class="absolute -bottom-32 left-1/2 size-56 -translate-x-1/2 rounded-full bg-primary/15"
                        />
                        <span
                            class="absolute top-8 left-1/2 flex size-14 -translate-x-1/2 items-center justify-center rounded-2xl bg-primary text-primary-foreground shadow-lg"
                            ><ShieldCheck class="size-7"
                        /></span>
                        <span
                            class="absolute top-24 left-[16%] flex size-11 items-center justify-center rounded-xl bg-card text-primary shadow-md"
                            ><LockKeyhole class="size-5"
                        /></span>
                        <span
                            class="absolute top-24 right-[16%] flex size-11 items-center justify-center rounded-xl bg-card text-primary shadow-md"
                            ><Smartphone class="size-5"
                        /></span>
                    </template>
                    <template v-else>
                        <div
                            class="absolute top-7 left-7 w-3/5 space-y-2 rounded-2xl rounded-bl-md border bg-card p-4 shadow-md"
                        >
                            <div class="h-2.5 rounded-full bg-primary/20" />
                            <div
                                class="h-2.5 w-2/3 rounded-full bg-primary/20"
                            />
                        </div>
                        <div
                            class="absolute top-24 right-7 flex w-3/5 items-center gap-3 rounded-2xl rounded-br-md bg-primary p-4 shadow-lg"
                        >
                            <MessageCircle
                                class="size-5 shrink-0 text-primary-foreground"
                            />
                            <div class="flex-1 space-y-2">
                                <div class="h-2 rounded-full bg-white/80" />
                                <div
                                    class="h-2 w-3/4 rounded-full bg-white/80"
                                />
                            </div>
                        </div>
                    </template>
                </div>
            </li>
        </ul>
        <ul
            class="mt-5 grid gap-5 sm:grid-cols-2"
            :class="features.length % 3 ? 'lg:grid-cols-4' : 'lg:grid-cols-3'"
        >
            <li
                v-for="(item, index) in features"
                :key="item.title"
                class="rounded-2xl border bg-card p-6 transition hover:border-primary/40 hover:shadow-md"
            >
                <span
                    class="flex size-11 items-center justify-center rounded-xl"
                    :class="iconColors[index % iconColors.length]"
                >
                    <component
                        :is="item.icon"
                        class="size-5"
                        aria-hidden="true"
                    />
                </span>
                <h3 class="mt-5 font-bold">{{ item.title }}</h3>
                <p class="mt-1.5 text-sm text-muted-foreground">
                    {{ item.text }}
                </p>
            </li>
        </ul>
    </section>

    <!-- How it works -->
    <section
        class="mx-auto w-full store-width px-4 py-16 sm:px-6 sm:py-20"
        aria-labelledby="steps-title"
    >
        <div class="mx-auto max-w-2xl text-center">
            <p
                class="text-sm font-semibold tracking-wider text-primary uppercase"
            >
                How it works
            </p>
            <h2
                id="steps-title"
                class="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl"
            >
                Online in three steps
            </h2>
        </div>
        <ol class="relative mt-12 grid gap-6 md:grid-cols-3">
            <div
                class="absolute top-7 right-[16%] left-[16%] hidden h-px bg-gradient-to-r from-transparent via-border to-transparent md:block"
                aria-hidden="true"
            />
            <li
                v-for="(step, index) in steps"
                :key="step.title"
                class="relative flex flex-col items-center text-center"
            >
                <span
                    class="relative flex size-14 items-center justify-center rounded-2xl border bg-card text-primary shadow-md"
                >
                    <component
                        :is="step.icon"
                        class="size-6"
                        aria-hidden="true"
                    />
                    <span
                        class="absolute -top-2 -right-2 flex size-6 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground"
                        >{{ index + 1 }}</span
                    >
                </span>
                <h3 class="mt-5 text-lg font-bold">{{ step.title }}</h3>
                <p class="mt-1.5 max-w-xs text-sm text-muted-foreground">
                    {{ step.text }}
                </p>
            </li>
        </ol>
    </section>

    <!-- Support -->
    <section class="border-y bg-muted/40" aria-labelledby="support-title">
        <div
            class="mx-auto grid w-full store-width items-center gap-10 px-4 py-16 sm:px-6 sm:py-20 lg:grid-cols-[1fr_1.3fr]"
        >
            <div>
                <h2
                    id="support-title"
                    class="text-3xl font-extrabold tracking-tight text-balance sm:text-4xl"
                >
                    Talk to a person, not a robot
                </h2>
                <p class="mt-4 max-w-md text-muted-foreground">
                    Not sure which plan fits, or stuck with your website? Write
                    to us. Our own team answers.
                </p>
                <Button
                    v-if="!isStaff"
                    size="lg"
                    class="mt-7 h-12 px-6 text-base"
                    @click="openChat()"
                >
                    <MessageCircle aria-hidden="true" /> Start a chat
                </Button>
            </div>
            <ul class="grid gap-4 sm:grid-cols-2">
                <li v-for="item in channels" :key="item.title">
                    <a
                        :href="item.href"
                        class="flex h-full items-start gap-4 rounded-2xl border bg-card p-5 shadow-sm transition outline-none hover:border-primary/40 hover:shadow-md focus-visible:ring-4 focus-visible:ring-ring/20"
                    >
                        <span
                            class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                        >
                            <component
                                :is="item.icon"
                                class="size-5"
                                aria-hidden="true"
                            />
                        </span>
                        <span class="min-w-0">
                            <span class="block font-bold">{{
                                item.title
                            }}</span>
                            <span
                                class="mt-0.5 block text-sm wrap-anywhere text-muted-foreground"
                                >{{ item.text }}</span
                            >
                        </span>
                    </a>
                </li>
            </ul>
        </div>
    </section>

    <!-- FAQ -->
    <section
        id="faq"
        class="mx-auto grid w-full store-width scroll-mt-20 gap-8 px-4 py-16 sm:px-6 sm:py-20 lg:grid-cols-[1fr_1.6fr] lg:gap-12"
        aria-labelledby="faq-title"
    >
        <div
            class="bg-ink relative flex flex-col overflow-hidden rounded-[2rem] p-8 text-white lg:min-h-96"
        >
            <h2
                id="faq-title"
                class="text-3xl font-extrabold tracking-tight sm:text-4xl"
            >
                Questions and answers
            </h2>
            <p class="mt-3 text-white/80">What people ask before they order.</p>
            <div class="mt-auto hidden gap-3 pt-10 lg:grid" aria-hidden="true">
                <div
                    v-for="n in 3"
                    :key="n"
                    class="flex items-center gap-2.5 rounded-xl border border-white/15 bg-white/10 px-4 py-3.5"
                >
                    <span class="size-2.5 rounded-full bg-emerald-400" />
                    <span class="size-2.5 rounded-full bg-white/30" />
                    <span class="ml-auto h-2 w-24 rounded-full bg-white/20" />
                </div>
            </div>
        </div>
        <div class="space-y-3">
            <details
                v-for="(item, index) in questions"
                :key="item.q"
                class="group rounded-2xl bg-muted/70 open:bg-card open:shadow-md open:ring-1 open:ring-border"
                :open="index === 0"
            >
                <summary
                    class="flex cursor-pointer list-none items-center justify-between gap-4 rounded-2xl px-5 py-4 font-bold outline-none focus-visible:ring-4 focus-visible:ring-ring/20 [&::-webkit-details-marker]:hidden"
                >
                    {{ item.q }}
                    <span
                        class="flex size-8 shrink-0 items-center justify-center rounded-full border bg-card"
                    >
                        <Plus
                            class="size-4 transition-transform group-open:rotate-45"
                            aria-hidden="true"
                        />
                    </span>
                </summary>
                <p
                    class="px-5 pb-5 text-sm leading-relaxed text-muted-foreground"
                >
                    {{ item.a }}
                </p>
            </details>
        </div>
    </section>

    <!-- Call to action -->
    <section class="mx-auto w-full store-width px-4 pb-20 sm:px-6">
        <div
            class="relative isolate overflow-hidden rounded-[2rem] bg-[oklch(0.2_0.04_275)] px-6 py-14 text-center text-white shadow-lg sm:px-12"
        >
            <div
                class="absolute inset-0 -z-10 opacity-90"
                style="
                    background:
                        radial-gradient(
                            60% 80% at 0% 0%,
                            color-mix(
                                in oklab,
                                var(--primary) 60%,
                                transparent
                            ),
                            transparent 70%
                        ),
                        radial-gradient(
                            50% 70% at 100% 100%,
                            color-mix(
                                in oklab,
                                var(--chart-2) 40%,
                                transparent
                            ),
                            transparent 70%
                        );
                "
                aria-hidden="true"
            />
            <h2
                class="mx-auto max-w-2xl text-3xl font-extrabold tracking-tight text-balance sm:text-4xl"
            >
                Ready to put your website online?
            </h2>
            <p class="mx-auto mt-3 max-w-xl text-white/75">
                Pick a plan in a minute. Your hosting is set up as soon as you
                pay.
            </p>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                <Button
                    size="lg"
                    class="h-12 bg-white px-6 text-base text-neutral-900 hover:bg-white/90"
                    as-child
                >
                    <a href="#plans"
                        >Get started <ArrowRight aria-hidden="true"
                    /></a>
                </Button>
                <Button
                    size="lg"
                    variant="outline"
                    class="h-12 border-white/25 bg-white/10 px-6 text-base text-white hover:bg-white/20 hover:text-white dark:border-white/25 dark:bg-white/10"
                    as-child
                >
                    <Link v-if="page.props.auth.user" :href="dashboard()"
                        >Go to your dashboard</Link
                    >
                    <AuthLink v-else to="register">Create an account</AuthLink>
                </Button>
            </div>
        </div>
    </section>
</template>
