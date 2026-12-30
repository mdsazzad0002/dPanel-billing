<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { reactive, watch } from 'vue';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { toUrl } from '@/lib/utils';
import type { NavItem, NavSection } from '@/types';

const props = defineProps<{ home: NavItem; sections: NavSection[] }>();

const page = usePage();

/** The page itself, or one below it when no other item fits better. */
function isActive(item: NavItem): boolean {
    const path = page.url.split(/[?#]/)[0];
    const fits = (href: NavItem['href']) => {
        const url = toUrl(href).split(/[?#]/)[0];

        return path === url || (url !== '/' && path.startsWith(`${url}/`))
            ? url.length
            : 0;
    };
    const best = Math.max(
        ...props.sections.flatMap((section) =>
            section.items.map((other) => fits(other.href)),
        ),
    );

    return fits(item.href) > 0 && fits(item.href) === best;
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

const look =
    'relative h-9 gap-3 px-3 font-medium text-sidebar-foreground/80 [&>svg]:text-muted-foreground data-[active=true]:bg-sidebar-primary/12 data-[active=true]:font-semibold data-[active=true]:text-sidebar-accent-foreground data-[active=true]:[&>svg]:text-sidebar-primary data-[active=true]:before:absolute data-[active=true]:before:inset-y-2 data-[active=true]:before:left-0 data-[active=true]:before:w-1 data-[active=true]:before:rounded-r-full data-[active=true]:before:bg-sidebar-primary';
</script>

<template>
    <SidebarGroup class="pb-0">
        <SidebarMenu>
            <SidebarMenuItem>
                <SidebarMenuButton
                    as-child
                    :is-active="page.url.split('?')[0] === toUrl(home.href)"
                    :tooltip="home.title"
                    :class="look"
                >
                    <Link :href="home.href">
                        <component :is="home.icon" aria-hidden="true" />
                        <span>{{ home.title }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
    <SidebarGroup
        v-for="section in sections"
        :key="section.title"
        class="py-0"
        :class="{
            'group-data-[collapsible=icon]:hidden':
                section.isClosed && !open[section.title],
        }"
    >
        <SidebarGroupLabel
            v-if="section.isClosed"
            as="button"
            type="button"
            class="w-full px-3 hover:text-sidebar-foreground"
            :aria-expanded="open[section.title]"
            @click="open[section.title] = !open[section.title]"
        >
            {{ section.title }}
            <ChevronRight
                class="ml-auto transition-transform"
                :class="{ 'rotate-90': open[section.title] }"
                aria-hidden="true"
            />
        </SidebarGroupLabel>
        <SidebarGroupLabel v-else-if="!section.isLink" class="px-3">{{
            section.title
        }}</SidebarGroupLabel>
        <SidebarMenu v-if="section.isLink">
            <SidebarMenuItem>
                <SidebarMenuButton
                    as-child
                    :is-active="section.items.some(isActive)"
                    :tooltip="section.title"
                    :class="look"
                >
                    <Link :href="section.items[0].href">
                        <component :is="section.icon" aria-hidden="true" />
                        <span>{{ section.title }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
        <SidebarMenu v-else-if="open[section.title]">
            <SidebarMenuItem v-for="item in section.items" :key="item.title">
                <SidebarMenuButton
                    as-child
                    :is-active="isActive(item)"
                    :tooltip="item.title"
                    :class="look"
                >
                    <Link
                        :href="item.href"
                        :aria-current="isActive(item) ? 'page' : undefined"
                    >
                        <component :is="item.icon" aria-hidden="true" />
                        <span class="flex-1 truncate">{{ item.title }}</span>
                        <!-- With only icons there is room for a dot. -->
                        <span
                            v-if="item.count"
                            class="min-w-5 rounded-full bg-red-600 px-1.5 text-center text-xs leading-5 font-semibold text-white tabular-nums group-data-[collapsible=icon]:absolute group-data-[collapsible=icon]:top-1 group-data-[collapsible=icon]:right-1 group-data-[collapsible=icon]:size-2 group-data-[collapsible=icon]:min-w-0 group-data-[collapsible=icon]:p-0 group-data-[collapsible=icon]:text-[0px]"
                            >{{ item.count
                            }}<span class="sr-only">
                                {{ item.countOf }}</span
                            ></span
                        >
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
