<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Mail, MessageCircle, Phone } from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import AuthLink from '@/components/AuthLink.vue';
import { categoryUrl } from '@/lib/categories';
import { openChat } from '@/lib/chatWidget';
import { dashboard, home } from '@/routes';
import { search } from '@/routes/domains';
import { create as openTicket } from '@/routes/tickets';

const page = usePage();
const year = new Date().getFullYear();
const support = computed(() => page.props.support);
const isStaff = computed(
    () => (page.props.auth.user?.role ?? 'client') !== 'client',
);

const columns = computed(() => [
    {
        title: 'Hosting',
        links: [
            ...page.props.store_categories.map((item) => ({
                label: item.label,
                href: categoryUrl(item.value),
            })),
            { label: 'All plans', href: `${home.url()}#plans` },
        ],
    },
    ...(page.props.sells_domains
        ? [
              {
                  title: 'Domains',
                  links: [
                      { label: 'Register a domain', href: search.url() },
                      { label: 'Domain prices', href: search.url() },
                  ],
              },
          ]
        : []),
    {
        title: 'Account',
        isAccount: true,
        links: page.props.auth.user
            ? [{ label: 'Dashboard', href: dashboard.url() }]
            : [],
    },
    {
        title: 'Help',
        links: [
            { label: 'Questions and answers', href: `${home.url()}#faq` },
            { label: 'Open a ticket', href: openTicket.url() },
        ],
    },
]);

const link =
    'rounded-sm text-white/75 outline-none transition-colors hover:text-white focus-visible:ring-2 focus-visible:ring-white/60';
</script>

<template>
    <footer>
        <!-- Three waves; the last one has the colour of the footer. -->
        <svg
            class="block h-20 w-full sm:h-32"
            viewBox="0 0 1440 160"
            preserveAspectRatio="none"
            aria-hidden="true"
        >
            <path
                class="fill-primary/15"
                d="M0 70C140 10 260 20 420 62S720 96 880 48s330-40 560 26v86H0Z"
            />
            <path
                class="fill-primary/35"
                d="M0 108c170 26 300-46 480-40s290 62 470 42 300-66 490-30v80H0Z"
            />
            <path
                style="fill: var(--ink)"
                d="M0 128c220-22 400 14 620 8s380-50 560-34 190 24 260 20v39H0Z"
            />
        </svg>

        <div class="bg-ink -mt-px text-white">
            <div class="mx-auto w-full store-width px-4 pt-10 pb-8 sm:px-6">
                <div
                    class="grid grid-cols-2 gap-10 lg:grid-cols-[1.6fr_repeat(4,1fr)]"
                >
                    <div class="col-span-2 space-y-5 lg:col-span-1">
                        <Link :href="home()" class="flex items-center">
                            <AppLogo />
                        </Link>
                        <p
                            v-if="page.props.tagline"
                            class="max-w-xs text-sm leading-relaxed text-white/75"
                        >
                            {{ page.props.tagline }}
                        </p>
                        <ul class="space-y-2.5 text-sm">
                            <li v-if="support.phone">
                                <a
                                    :href="`tel:${support.phone.replace(/[^0-9+]/g, '')}`"
                                    class="inline-flex items-center gap-2.5"
                                    :class="link"
                                >
                                    <Phone class="size-4" aria-hidden="true" />
                                    {{ support.phone }}
                                </a>
                            </li>
                            <li v-if="support.email">
                                <a
                                    :href="`mailto:${support.email}`"
                                    class="inline-flex items-center gap-2.5 break-all"
                                    :class="link"
                                >
                                    <Mail class="size-4" aria-hidden="true" />
                                    {{ support.email }}
                                </a>
                            </li>
                            <li v-if="!isStaff">
                                <button
                                    type="button"
                                    class="inline-flex cursor-pointer items-center gap-2.5"
                                    :class="link"
                                    @click="openChat()"
                                >
                                    <MessageCircle
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    Live chat
                                </button>
                            </li>
                        </ul>
                    </div>

                    <nav
                        v-for="column in columns"
                        :key="column.title"
                        :aria-label="column.title"
                    >
                        <h2
                            class="text-xs font-bold tracking-widest text-white uppercase"
                        >
                            {{ column.title }}
                        </h2>
                        <ul class="mt-4 space-y-3 text-sm">
                            <li v-for="item in column.links" :key="item.label">
                                <Link :href="item.href" :class="link">{{
                                    item.label
                                }}</Link>
                            </li>
                            <template
                                v-if="
                                    'isAccount' in column &&
                                    !page.props.auth.user
                                "
                            >
                                <li>
                                    <AuthLink to="login" :class="link"
                                        >Log in</AuthLink
                                    >
                                </li>
                                <li>
                                    <AuthLink to="register" :class="link"
                                        >Create an account</AuthLink
                                    >
                                </li>
                            </template>
                        </ul>
                    </nav>
                </div>

                <div
                    v-if="page.props.payment_methods.length"
                    class="mt-12 border-t border-white/10 pt-7"
                >
                    <h2 class="text-xs font-bold tracking-widest uppercase">
                        We accept
                    </h2>
                    <ul class="mt-3 flex flex-wrap gap-2">
                        <li
                            v-for="method in page.props.payment_methods"
                            :key="method"
                            class="rounded-lg bg-white px-3 py-2 text-xs font-bold text-neutral-800"
                        >
                            {{ method }}
                        </li>
                    </ul>
                </div>

                <!-- Room on the right for the chat button. -->
                <p
                    class="mt-8 border-t border-white/10 pt-6 pr-16 text-xs text-white/70"
                >
                    © {{ year }} {{ page.props.name }}. All rights reserved.
                </p>
            </div>
        </div>
    </footer>
</template>
