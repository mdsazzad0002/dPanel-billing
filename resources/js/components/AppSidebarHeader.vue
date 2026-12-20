<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ShoppingCart } from '@lucide/vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import AccountMenu from '@/components/AccountMenu.vue';
import CartButton from '@/components/CartButton.vue';
import HeaderCounts from '@/components/HeaderCounts.vue';
import HeaderSearch from '@/components/HeaderSearch.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { home } from '@/routes';
import type { BreadcrumbItem } from '@/types';

const page = usePage();

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);
</script>

<template>
    <header
        class="sticky top-0 z-20 flex h-16 shrink-0 items-center gap-2 border-b bg-card px-4 shadow-xs"
    >
        <div class="flex items-center gap-2">
            <SidebarTrigger class="-ml-1" />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </template>
        </div>
        <div class="ml-auto flex min-w-0 flex-1 items-center justify-end gap-2">
            <HeaderSearch />
            <Button
                v-if="page.props.auth.user.role === 'client'"
                class="hidden shrink-0 xl:inline-flex"
                as-child
            >
                <Link :href="`${home.url()}#plans`"
                    ><ShoppingCart aria-hidden="true" /> New order</Link
                >
            </Button>
            <div class="flex shrink-0 items-center">
                <CartButton v-if="page.props.cart_count" />
                <HeaderCounts />
                <ThemeToggle class="shrink-0" />
            </div>
            <AccountMenu />
        </div>
    </header>
</template>
