<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ShoppingCart } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/cart';

const page = usePage();
</script>

<template>
    <Button variant="ghost" size="icon" class="relative size-9" as-child>
        <Link
            :href="index()"
            title="Your cart"
            :aria-label="`Your cart: ${page.props.cart_count}`"
        >
            <ShoppingCart class="size-5" aria-hidden="true" />
            <span
                v-if="page.props.cart_count"
                class="absolute -top-0.5 -right-0.5 flex h-4.5 min-w-4.5 items-center justify-center rounded-full bg-primary px-1 text-[0.6875rem] leading-none font-semibold text-primary-foreground tabular-nums"
                aria-hidden="true"
                >{{ page.props.cart_count }}</span
            >
        </Link>
    </Button>
</template>
