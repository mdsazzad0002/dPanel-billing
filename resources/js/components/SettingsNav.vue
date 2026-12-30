<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { useTemplateRef, watch } from 'vue';
import { toUrl } from '@/lib/utils';
import type { SettingPage } from '@/types';

/** The pages of a settings area: a menu on the left, or tabs on top of a small screen. */
defineProps<{ pages: SettingPage[] }>();

const page = usePage();
const nav = useTemplateRef<HTMLElement>('nav');

const isCurrent = (item: SettingPage) => {
    const path = page.url.split('?')[0];

    return path === toUrl(item.href) || path.startsWith(`${toUrl(item.href)}/`);
};

// On a small screen the tabs are a row on top, and do not all fit.
watch(
    () => [page.url, nav.value],
    () => {
        const current = nav.value?.querySelector<HTMLElement>('[aria-current]');

        if (nav.value && current) {
            nav.value.scrollLeft = current.offsetLeft - 16;
        }
    },
    { flush: 'post' },
);
</script>

<template>
    <nav
        ref="nav"
        class="relative -mt-2 mb-6 flex gap-1 overflow-x-auto border-b xl:sticky xl:top-22 xl:mt-0 xl:mb-0 xl:w-64 xl:shrink-0 xl:flex-col xl:overflow-visible xl:rounded-2xl xl:border xl:bg-card xl:p-2 xl:shadow-sm"
        aria-label="Settings"
    >
        <Link
            v-for="item in pages"
            :key="item.title"
            :href="item.href"
            class="group flex items-center gap-2 border-b-2 px-4 py-2.5 text-sm font-medium whitespace-nowrap transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:ring-inset xl:gap-3 xl:rounded-xl xl:border-b-0 xl:px-2.5 xl:py-2"
            :class="
                isCurrent(item)
                    ? 'border-primary text-foreground xl:bg-primary/10'
                    : 'border-transparent text-muted-foreground hover:text-foreground xl:text-foreground/80 xl:hover:bg-muted'
            "
            :aria-current="isCurrent(item) ? 'page' : undefined"
        >
            <span
                class="flex shrink-0 items-center justify-center transition-colors xl:size-9 xl:rounded-lg"
                :class="
                    isCurrent(item)
                        ? 'text-primary xl:bg-primary xl:text-primary-foreground'
                        : 'xl:bg-muted xl:text-muted-foreground xl:group-hover:text-foreground'
                "
            >
                <component :is="item.icon" class="size-4" aria-hidden="true" />
            </span>
            <span class="min-w-0">
                <span
                    class="block"
                    :class="{ 'xl:font-semibold': isCurrent(item) }"
                    >{{ item.title }}</span
                >
                <span
                    class="hidden truncate text-xs font-normal text-muted-foreground xl:block"
                    >{{ item.hint }}</span
                >
            </span>
        </Link>
    </nav>
</template>
