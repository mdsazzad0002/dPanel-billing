<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Check,
    ChevronDown,
    CircleHelp,
    Globe,
    LayoutGrid,
    LifeBuoy,
    LogIn,
    Menu,
    MessageCircle,
    Phone,
    Search,
    Server,
    Tags,
    UserPlus,
    UserRound,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import type { Component } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import AuthLink from '@/components/AuthLink.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    NavigationMenu,
    NavigationMenuContent,
    NavigationMenuItem,
    NavigationMenuLink,
    NavigationMenuList,
    NavigationMenuTrigger,
} from '@/components/ui/navigation-menu';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { categoryIcons, categoryUrl } from '@/lib/categories';
import { openChat } from '@/lib/chatWidget';
import { dashboard, home } from '@/routes';
import { search } from '@/routes/domains';
import { create as openTicket, index as tickets } from '@/routes/tickets';

type Item = { title: string; text: string; href: string; icon: Component };
type Section = {
    title: string;
    items: Item[];
    /** The grey part on the right. */
    why: { title: string; icon: Component; points: string[] };
    all?: { title: string; href: string };
};

const page = usePage();
const user = computed(() => page.props.auth.user);
// They answer chats; they do not start one.
const isStaff = computed(() => (user.value?.role ?? 'client') !== 'client');
const phone = computed(() => page.props.support.phone);
const phoneUrl = computed(() => `tel:${phone.value?.replace(/[^0-9+]/g, '')}`);
const plansUrl = `${home.url()}#plans`;

// Which menu is open; the page behind it gets darker.
const openMenu = ref('');
const isSheetOpen = ref(false);

const sections = computed<Section[]>(() => [
    ...(page.props.store_categories.length
        ? [
              {
                  title: 'Hosting',
                  items: page.props.store_categories.map((item) => ({
                      title: item.label,
                      text: item.description,
                      href: categoryUrl(item.value),
                      icon: categoryIcons[item.value] ?? Server,
                  })),
                  why: {
                      title: `Why ${page.props.name}`,
                      icon: Server,
                      points: [
                          'Set up right after you pay online',
                          'One easy control panel',
                          'Move to a bigger plan any time',
                      ],
                  },
                  all: { title: 'View all plans', href: plansUrl },
              },
          ]
        : []),
    ...(page.props.sells_domains
        ? [
              {
                  title: 'Domains',
                  items: [
                      {
                          title: 'Register a domain',
                          text: 'Find a free name and make it yours',
                          href: search.url(),
                          icon: Search,
                      },
                      {
                          title: 'Domain prices',
                          text: 'Every ending, with its yearly price',
                          href: search.url(),
                          icon: Tags,
                      },
                  ],
                  why: {
                      title: 'In your own hands',
                      icon: Globe,
                      points: [
                          'Edit DNS records yourself',
                          'Auto renew',
                          'Lock against transfer',
                      ],
                  },
              },
          ]
        : []),
    {
        title: 'Support',
        items: [
            {
                title: 'Open a ticket',
                text: 'For anything that takes longer',
                href: openTicket.url(),
                icon: LifeBuoy,
            },
            {
                title: 'My tickets',
                text: 'Read our answers',
                href: tickets.url(),
                icon: LayoutGrid,
            },
            {
                title: 'Questions and answers',
                text: 'Plans, payment and getting started',
                href: `${home.url()}#faq`,
                icon: CircleHelp,
            },
        ],
        why: {
            title: 'Real people',
            icon: MessageCircle,
            points: [
                'Our own team answers',
                'Chat without an account',
                'An email when your ticket is answered',
            ],
        },
    },
]);

/** The same page in another currency. */
function currencyUrl(code: string): string {
    const url = new URL(page.url, 'http://x');
    url.searchParams.set('currency', code);

    return url.pathname + url.search;
}

function chatFromSheet(): void {
    isSheetOpen.value = false;
    openChat();
}

const onInk =
    'text-white outline-none hover:bg-white/10 hover:text-white focus-visible:ring-[3px] focus-visible:ring-white/50 dark:hover:bg-white/10';
const trigger =
    'h-10 rounded-full bg-transparent px-4 text-[0.9375rem] text-white hover:bg-white/10 hover:text-white focus:bg-white/10 focus:text-white data-[state=open]:bg-white/15 data-[state=open]:text-white data-[state=open]:hover:bg-white/15 data-[state=open]:focus:bg-white/15';
</script>

<template>
    <!-- Contact strip; it scrolls away. -->
    <div
        class="border-b border-white/10 bg-[var(--ink)] text-[0.8125rem] text-white"
    >
        <div
            class="mx-auto flex h-10 w-full store-width items-center gap-5 px-4 sm:px-6"
        >
            <a
                v-if="phone"
                :href="phoneUrl"
                class="flex items-center gap-1.5 hover:underline"
            >
                <Phone class="size-3.5" aria-hidden="true" />
                {{ phone }}
            </a>
            <button
                v-if="!isStaff"
                type="button"
                class="flex cursor-pointer items-center gap-1.5 hover:underline"
                @click="openChat()"
            >
                <MessageCircle class="size-3.5" aria-hidden="true" />
                Live chat
            </button>
            <DropdownMenu v-if="page.props.currency_choice.all.length > 1">
                <DropdownMenuTrigger as-child>
                    <button
                        type="button"
                        class="ml-auto flex cursor-pointer items-center gap-1 rounded-md px-2 py-1 font-semibold"
                        :class="onInk"
                        :aria-label="`Currency, ${page.props.currency_choice.current}`"
                    >
                        {{ page.props.currency_choice.current }}
                        <ChevronDown class="size-3.5" aria-hidden="true" />
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="min-w-28 rounded-xl">
                    <DropdownMenuItem
                        v-for="code in page.props.currency_choice.all"
                        :key="code"
                        as-child
                    >
                        <Link :href="currencyUrl(code)" preserve-scroll>
                            {{ code }}
                            <Check
                                v-if="
                                    code === page.props.currency_choice.current
                                "
                                class="ml-auto"
                                aria-label="chosen"
                            />
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    </div>

    <Transition
        enter-active-class="transition-opacity duration-200"
        enter-from-class="opacity-0"
        leave-active-class="transition-opacity duration-150"
        leave-to-class="opacity-0"
    >
        <div
            v-if="openMenu"
            class="pointer-events-none fixed inset-0 z-20 hidden bg-black/50 lg:block"
            aria-hidden="true"
        />
    </Transition>

    <header class="sticky top-0 z-30 bg-[var(--ink)] text-white shadow-lg">
        <div
            class="mx-auto flex h-[4.5rem] w-full store-width items-center gap-2 px-4 sm:px-6"
        >
            <!-- The menu on phones and tablets. -->
            <Sheet v-model:open="isSheetOpen">
                <SheetTrigger as-child>
                    <Button
                        variant="ghost"
                        size="icon"
                        class="-ml-2 lg:hidden"
                        :class="onInk"
                        aria-label="Open the menu"
                    >
                        <Menu class="size-6" />
                    </Button>
                </SheetTrigger>
                <SheetContent
                    side="left"
                    class="w-full max-w-sm gap-0 overflow-y-auto p-0 [&>button]:text-white"
                >
                    <div class="bg-[var(--ink)] p-5 text-white">
                        <SheetTitle class="flex items-center text-white">
                            <AppLogo />
                        </SheetTitle>
                        <SheetDescription class="sr-only"
                            >Store menu</SheetDescription
                        >
                    </div>
                    <nav class="space-y-6 p-5" aria-label="Menu">
                        <div v-for="section in sections" :key="section.title">
                            <p
                                class="mb-2 text-xs font-bold tracking-wider text-muted-foreground uppercase"
                            >
                                {{ section.title }}
                            </p>
                            <Link
                                v-for="item in section.items"
                                :key="item.title"
                                :href="item.href"
                                class="flex items-center gap-3 rounded-xl px-2 py-2.5 hover:bg-accent"
                                @click="isSheetOpen = false"
                            >
                                <component
                                    :is="item.icon"
                                    class="size-5 shrink-0 text-primary"
                                    aria-hidden="true"
                                />
                                <span>
                                    <span class="block text-sm font-semibold">{{
                                        item.title
                                    }}</span>
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{ item.text }}</span
                                    >
                                </span>
                            </Link>
                        </div>
                        <div class="grid gap-2 border-t pt-6">
                            <Button v-if="!isStaff" @click="chatFromSheet">
                                <MessageCircle aria-hidden="true" /> Live chat
                            </Button>
                            <Button v-if="phone" variant="outline" as-child>
                                <a :href="phoneUrl"
                                    ><Phone aria-hidden="true" /> {{ phone }}</a
                                >
                            </Button>
                        </div>
                    </nav>
                </SheetContent>
            </Sheet>

            <Link
                :href="home()"
                class="flex min-w-0 items-center rounded-md outline-none focus-visible:ring-[3px] focus-visible:ring-white/50"
            >
                <AppLogo />
            </Link>

            <NavigationMenu
                v-model="openMenu"
                class="ml-6 hidden lg:flex"
                :viewport="false"
                aria-label="Store"
            >
                <NavigationMenuList class="gap-1">
                    <NavigationMenuItem
                        v-for="section in sections"
                        :key="section.title"
                        :value="section.title"
                    >
                        <NavigationMenuTrigger :class="trigger">{{
                            section.title
                        }}</NavigationMenuTrigger>
                        <NavigationMenuContent
                            class="p-0 group-data-[viewport=false]/navigation-menu:mt-3 group-data-[viewport=false]/navigation-menu:rounded-2xl group-data-[viewport=false]/navigation-menu:shadow-lg md:pr-0"
                        >
                            <div class="w-[37rem] xl:w-[42rem]">
                                <div
                                    class="grid grid-cols-[1fr_13rem] xl:grid-cols-[1fr_15rem]"
                                >
                                    <div class="p-4">
                                        <p
                                            class="px-2 text-xs font-bold tracking-wider text-muted-foreground uppercase"
                                        >
                                            {{ section.title }}
                                        </p>
                                        <div class="mt-2 grid grid-cols-2">
                                            <NavigationMenuLink
                                                v-for="item in section.items"
                                                :key="item.title"
                                                as-child
                                            >
                                                <Link
                                                    :href="item.href"
                                                    class="flex-row gap-3 rounded-xl p-2.5"
                                                >
                                                    <component
                                                        :is="item.icon"
                                                        class="mt-0.5 size-[1.125rem] shrink-0"
                                                        aria-hidden="true"
                                                    />
                                                    <span class="min-w-0">
                                                        <span
                                                            class="block font-bold"
                                                            >{{
                                                                item.title
                                                            }}</span
                                                        >
                                                        <span
                                                            class="mt-0.5 block text-xs leading-snug text-muted-foreground"
                                                            >{{
                                                                item.text
                                                            }}</span
                                                        >
                                                    </span>
                                                </Link>
                                            </NavigationMenuLink>
                                        </div>
                                        <NavigationMenuLink
                                            v-if="section.all"
                                            as-child
                                        >
                                            <Link
                                                :href="section.all.href"
                                                class="mt-1 w-fit flex-row items-center gap-2 rounded-xl p-2.5 font-bold text-primary"
                                            >
                                                {{ section.all.title }}
                                                <ArrowRight
                                                    class="size-4 text-primary"
                                                    aria-hidden="true"
                                                />
                                            </Link>
                                        </NavigationMenuLink>
                                    </div>
                                    <div class="bg-muted p-5">
                                        <p
                                            class="flex items-center gap-3 font-bold"
                                        >
                                            <span
                                                class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/15 text-primary"
                                            >
                                                <component
                                                    :is="section.why.icon"
                                                    class="size-5"
                                                    aria-hidden="true"
                                                />
                                            </span>
                                            {{ section.why.title }}
                                        </p>
                                        <ul class="mt-4 space-y-2.5 text-sm">
                                            <li
                                                v-for="point in section.why
                                                    .points"
                                                :key="point"
                                                class="flex gap-2.5"
                                            >
                                                <Check
                                                    class="mt-0.5 size-4 shrink-0 text-primary"
                                                    stroke-width="2.5"
                                                    aria-hidden="true"
                                                />
                                                {{ point }}
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                                <div
                                    class="flex items-center gap-2 border-t px-5 py-3"
                                >
                                    <CircleHelp
                                        class="size-5 text-primary"
                                        aria-hidden="true"
                                    />
                                    <span class="mr-auto text-sm font-bold"
                                        >Need help?</span
                                    >
                                    <Button
                                        v-if="phone"
                                        size="sm"
                                        variant="outline"
                                        as-child
                                        ><a :href="phoneUrl"
                                            ><Phone aria-hidden="true" />
                                            {{ phone }}</a
                                        ></Button
                                    >
                                    <Button
                                        v-if="!isStaff"
                                        size="sm"
                                        @click="
                                            openMenu = '';
                                            openChat();
                                        "
                                        >Live chat</Button
                                    >
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        class="border-primary text-primary hover:text-primary"
                                        as-child
                                        ><Link :href="openTicket()"
                                            >Open a ticket</Link
                                        ></Button
                                    >
                                </div>
                            </div>
                        </NavigationMenuContent>
                    </NavigationMenuItem>
                    <NavigationMenuItem>
                        <Link
                            :href="plansUrl"
                            class="inline-flex items-center font-medium"
                            :class="[trigger, onInk]"
                            >Pricing</Link
                        >
                    </NavigationMenuItem>
                </NavigationMenuList>
            </NavigationMenu>

            <div class="ml-auto flex shrink-0 items-center gap-1">
                <ThemeToggle :class="[onInk, 'rounded-full']" />
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="rounded-full"
                            :class="onInk"
                            :aria-label="
                                user
                                    ? `Your account, ${user.name}`
                                    : 'Log in or sign up'
                            "
                        >
                            <UserRound class="size-5" aria-hidden="true" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="end"
                        class="min-w-56 rounded-xl p-2"
                    >
                        <template v-if="user">
                            <DropdownMenuItem class="sm:hidden" as-child>
                                <Link :href="dashboard()" class="w-full"
                                    ><LayoutGrid aria-hidden="true" />
                                    Dashboard</Link
                                >
                            </DropdownMenuItem>
                            <UserMenuContent :user="user" />
                        </template>
                        <template v-else>
                            <DropdownMenuItem as-child>
                                <AuthLink to="login" class="w-full py-2.5"
                                    ><LogIn aria-hidden="true" /> Log
                                    in</AuthLink
                                >
                            </DropdownMenuItem>
                            <DropdownMenuItem as-child>
                                <AuthLink to="register" class="w-full py-2.5"
                                    ><UserPlus aria-hidden="true" /> Create an
                                    account</AuthLink
                                >
                            </DropdownMenuItem>
                        </template>
                    </DropdownMenuContent>
                </DropdownMenu>
                <Button
                    class="ml-2 hidden rounded-full border border-white/25 px-5 sm:inline-flex"
                    as-child
                >
                    <Link v-if="user" :href="dashboard()">Dashboard</Link>
                    <AuthLink v-else to="login">Log in</AuthLink>
                </Button>
            </div>
        </div>
    </header>
</template>
