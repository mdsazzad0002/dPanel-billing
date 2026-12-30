import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavSection = {
    title: string;
    /** Only for one that is a link itself. */
    icon?: LucideIcon;
    /** Goes to the first item; the others only tell that you are in it. */
    isLink?: boolean;
    /** Not needed every day: only its title shows until it is opened. */
    isClosed?: boolean;
    /** `countOf` says what the number is, for people who do not see it. */
    items: (NavItem & { count?: number; countOf?: string })[];
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
};

/** In the menu of a settings area; the hint says what is on the page. */
export type SettingPage = NavItem & { hint: string };
