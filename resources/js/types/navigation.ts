import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
};

export type NavMenuItem = NavItem & {
    icon: LucideIcon;
    count?: number;
    /** What the number is, for people who do not see it. */
    countOf?: string;
    /** Other pages that belong to it. */
    alsoFor?: NavItem['href'][];
};

export type NavSection = {
    title: string;
    /** Not needed every day: it opens when you click on the title. */
    isClosed?: boolean;
    items: NavMenuItem[];
};
