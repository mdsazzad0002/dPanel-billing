<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { reactive, watch } from 'vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { toUrl } from '@/lib/utils';
import type { NavMenuItem, NavSection } from '@/types';

const props = defineProps<{ sections: NavSection[] }>();

const page = usePage();
const { isMobile, setOpenMobile } = useSidebar();

/** How well it fits the page you are on: the page itself, or one below it. */
function fits(item: NavMenuItem): number {
    const path = page.url.split(/[?#]/)[0];

    return Math.max(
        ...[item.href, ...(item.alsoFor ?? [])].map((href) => {
            const url = toUrl(href).split(/[?#]/)[0];

            return path === url || (url !== '/' && path.startsWith(`${url}/`))
                ? url.length
                : 0;
        }),
    );
}

/** Only the one that fits best. */
function isActive(item: NavMenuItem): boolean {
    const best = Math.max(
        ...props.sections.flatMap((section) => section.items.map(fits)),
    );

    return fits(item) > 0 && fits(item) === best;
}

const open = reactive<Record<string, boolean>>({});

// Where you are is always open; the others stay as you left them.
watch(
    () => page.url,
    () => {
        for (const section of props.sections) {
            open[section.title] =
                section.items.some(isActive) ||
                (open[section.title] ?? !section.isClosed);
        }
    },
    { immediate: true },
);

// On a phone the menu lies over the page, so it goes away when you have chosen.
// Not at once: it is made when it opens.
watch(
    () => page.url,
    () => {
        if (isMobile.value) {
            setOpenMobile(false);
        }
    },
);
</script>

<template>
    <Collapsible
        v-for="section in sections"
        :key="section.title"
        v-model:open="open[section.title]"
        :disabled="!section.isClosed"
        as-child
    >
        <SidebarGroup class="px-2 py-1">
            <SidebarGroupLabel
                class="h-7 text-[0.6875rem] font-semibold tracking-wider text-sidebar-foreground/75 uppercase"
                :as-child="section.isClosed"
            >
                <CollapsibleTrigger
                    v-if="section.isClosed"
                    class="w-full hover:text-sidebar-accent-foreground"
                >
                    {{ section.title }}
                    <ChevronDown
                        class="ml-auto transition-transform"
                        :class="{ '-rotate-90': !open[section.title] }"
                        aria-hidden="true"
                    />
                </CollapsibleTrigger>
                <template v-else>{{ section.title }}</template>
            </SidebarGroupLabel>
            <CollapsibleContent>
                <SidebarMenu class="gap-0.5">
                    <SidebarMenuItem
                        v-for="item in section.items"
                        :key="item.title"
                    >
                        <SidebarMenuButton
                            as-child
                            :is-active="isActive(item)"
                            :tooltip="item.title"
                            class="h-9 gap-3 px-2.5 data-[active=true]:bg-primary data-[active=true]:text-primary-foreground data-[active=true]:shadow-sm"
                        >
                            <Link
                                :href="item.href"
                                :aria-current="
                                    isActive(item) ? 'page' : undefined
                                "
                            >
                                <component :is="item.icon" aria-hidden="true" />
                                <span class="flex-1 truncate">{{
                                    item.title
                                }}</span>
                                <span
                                    v-if="item.count"
                                    class="rounded-full bg-red-600 px-1.5 text-xs leading-5 font-semibold text-white tabular-nums group-data-[collapsible=icon]:hidden"
                                    >{{ item.count
                                    }}<span class="sr-only">
                                        {{ item.countOf }}</span
                                    ></span
                                >
                            </Link>
                        </SidebarMenuButton>
                        <!-- With only icons: a dot instead of the number. -->
                        <span
                            v-if="item.count"
                            class="pointer-events-none absolute top-1 right-1 hidden size-2 rounded-full bg-red-500 group-data-[collapsible=icon]:block"
                            aria-hidden="true"
                        ></span>
                    </SidebarMenuItem>
                </SidebarMenu>
            </CollapsibleContent>
        </SidebarGroup>
    </Collapsible>
</template>
