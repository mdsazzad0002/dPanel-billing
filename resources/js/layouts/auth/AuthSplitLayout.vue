<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Globe, ReceiptText, ShieldCheck } from '@lucide/vue';

const page = usePage();

defineProps<{
    title?: string;
    description?: string;
}>();

const points = [
    {
        icon: Globe,
        title: 'Hosting and domains together',
        text: 'Order, renew and manage them in one account.',
    },
    {
        icon: ReceiptText,
        title: 'Clear invoices',
        text: 'See what is due and pay online in seconds.',
    },
    {
        icon: ShieldCheck,
        title: 'A protected account',
        text: 'Two-step login keeps others out.',
    },
];
</script>

<template>
    <!-- Inside the store: its header is above this and its footer below. -->
    <div class="mx-auto w-full store-width px-4 py-8 sm:px-6 lg:py-14">
        <div
            class="grid overflow-hidden rounded-3xl border bg-card shadow-sm lg:grid-cols-2"
        >
            <section
                class="flex items-center justify-center px-6 py-10 sm:px-10 lg:py-16"
            >
                <div class="auth-fields w-full max-w-[26rem]">
                    <div class="mb-8">
                        <h1
                            v-if="title"
                            class="text-3xl font-bold tracking-tight"
                        >
                            {{ title }}
                        </h1>
                        <p
                            v-if="description"
                            class="mt-2 text-muted-foreground"
                        >
                            {{ description }}
                        </p>
                    </div>
                    <slot />
                </div>
            </section>

            <!-- What the account is for: only on wide screens. -->
            <aside
                class="bg-hero relative hidden items-center justify-center overflow-hidden p-12 text-white lg:flex"
            >
                <div
                    class="pointer-events-none absolute inset-0 [background-image:linear-gradient(to_right,rgb(255_255_255/0.05)_1px,transparent_1px),linear-gradient(to_bottom,rgb(255_255_255/0.05)_1px,transparent_1px)] [mask-image:radial-gradient(ellipse_at_center,black_30%,transparent_80%)] [background-size:44px_44px]"
                />
                <div class="relative w-full max-w-lg">
                    <p class="text-on-ink text-sm font-semibold">
                        {{ page.props.name }}
                    </p>
                    <h2
                        class="mt-3 text-4xl leading-tight font-bold tracking-tight text-balance"
                    >
                        {{
                            page.props.tagline ||
                            'Everything for your website, in one place.'
                        }}
                    </h2>
                    <ul class="mt-10 space-y-3">
                        <li
                            v-for="point in points"
                            :key="point.title"
                            class="flex items-center gap-4 rounded-2xl bg-white/8 p-4 ring-1 ring-white/10"
                        >
                            <span
                                class="text-on-ink flex size-11 shrink-0 items-center justify-center rounded-xl bg-white/10"
                            >
                                <component
                                    :is="point.icon"
                                    class="size-5"
                                    aria-hidden="true"
                                />
                            </span>
                            <span>
                                <span class="block font-semibold">{{
                                    point.title
                                }}</span>
                                <span class="block text-sm text-white/75">{{
                                    point.text
                                }}</span>
                            </span>
                        </li>
                    </ul>
                </div>
            </aside>
        </div>
    </div>
</template>
