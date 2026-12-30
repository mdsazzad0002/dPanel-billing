<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    ChartNoAxesColumn,
    ExternalLink,
    Globe,
    HardDrive,
    History,
    LayoutGrid,
    LifeBuoy,
    MessageSquarePlus,
    MessagesSquare,
    Package,
    ReceiptText,
    Search,
    Server,
    Settings,
    ShoppingCart,
    Tags,
    TicketPercent,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavSections from '@/components/NavSections.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { settingPages } from '@/lib/settingPages';
import { dashboard, home } from '@/routes';
import { index as activity } from '@/routes/admin/activity';
import { index as chats } from '@/routes/admin/chats';
import { index as coupons } from '@/routes/admin/coupons';
import { index as customers } from '@/routes/admin/customers';
import { index as adminDomains } from '@/routes/admin/domains';
import { index as adminInvoices } from '@/routes/admin/invoices';
import { index as plans } from '@/routes/admin/plans';
import { show as income } from '@/routes/admin/reports';
import { index as servers } from '@/routes/admin/servers';
import { index as adminServices } from '@/routes/admin/services';
import { index as adminTickets } from '@/routes/admin/tickets';
import { index as tlds } from '@/routes/admin/tlds';
import { index as transfers } from '@/routes/admin/transfers';
import { index as domains, search as findDomain } from '@/routes/domains';
import { index as invoices } from '@/routes/invoices';
import { index as services } from '@/routes/services';
import { create as openTicket, index as tickets } from '@/routes/tickets';
import type { NavItem, NavSection } from '@/types';

const start: NavItem = {
    title: 'Dashboard',
    href: dashboard(),
    icon: LayoutGrid,
};

const page = usePage();

type Item = NavSection['items'][number];

const staffTickets = computed<Item>(() => ({
    title: 'Tickets',
    href: adminTickets(),
    icon: LifeBuoy,
    count: page.props.open_tickets ?? undefined,
    countOf: 'wait for an answer',
}));

const staffChats = computed<Item>(() => ({
    title: 'Live chat',
    href: chats(),
    icon: MessagesSquare,
    count: page.props.open_chats ?? undefined,
    countOf: 'wait for an answer',
}));

const ownItems = computed<Item[]>(() => [
    { title: 'My hosting', href: services(), icon: HardDrive },
    { title: 'My domains', href: domains(), icon: Globe },
]);

const ownInvoices = computed<Item>(() => ({
    title: 'My invoices',
    href: invoices(),
    icon: ReceiptText,
    count: page.props.unpaid_invoices,
    countOf: 'unpaid',
}));

const adminSections = computed<NavSection[]>(() => [
    {
        title: 'Customers',
        items: [
            { title: 'Customers', href: customers(), icon: Users },
            {
                title: 'Hosting',
                href: adminServices(),
                icon: HardDrive,
                count: page.props.staff_todo?.services,
                countOf: 'need attention',
            },
            {
                title: 'Domains',
                href: adminDomains(),
                icon: Globe,
                count: page.props.staff_todo?.domains,
                countOf: 'need attention',
            },
            {
                title: 'Invoices',
                href: adminInvoices(),
                icon: ReceiptText,
                count: page.props.staff_todo?.invoices,
                countOf: 'with a payment to check',
            },
        ],
    },
    { title: 'Support', items: [staffTickets.value, staffChats.value] },
    {
        title: 'Products',
        items: [
            { title: 'Plans', href: plans(), icon: Package },
            { title: 'Domain prices', href: tlds(), icon: Tags },
            { title: 'Coupons', href: coupons(), icon: TicketPercent },
        ],
    },
    {
        title: 'System',
        items: [
            { title: 'Servers', href: servers(), icon: Server },
            {
                title: 'Transfers',
                href: transfers(),
                icon: ArrowLeftRight,
                count: page.props.staff_todo?.transfers,
                countOf: 'need attention',
            },
            { title: 'Income', href: income(), icon: ChartNoAxesColumn },
            { title: 'Activity', href: activity(), icon: History },
        ],
    },
    { title: 'Settings', icon: Settings, isLink: true, items: settingPages },
    {
        title: 'My account',
        isClosed: true,
        items: [...ownItems.value, ownInvoices.value],
    },
]);

const customerSections = computed<NavSection[]>(() => [
    { title: 'Services', items: ownItems.value },
    {
        title: 'Order',
        items: [
            {
                title: 'Order hosting',
                href: `${home.url()}#plans`,
                icon: ShoppingCart,
            },
            { title: 'Register a domain', href: findDomain(), icon: Search },
        ],
    },
    {
        title: 'Billing and support',
        items: [
            ownInvoices.value,
            {
                title: 'My tickets',
                href: tickets(),
                icon: LifeBuoy,
                count: page.props.answered_tickets,
                countOf: 'answered',
            },
            {
                title: 'Open a ticket',
                href: openTicket(),
                icon: MessageSquarePlus,
            },
        ],
    },
]);

const sections = computed(() => {
    switch (page.props.auth.user?.role) {
        case 'admin':
            return adminSections.value;
        case 'staff':
            return [
                {
                    title: 'Customers',
                    items: [staffTickets.value, staffChats.value],
                },
                ...customerSections.value,
            ];
        default:
            return customerSections.value;
    }
});

const area = computed(() => {
    switch (page.props.auth.user?.role) {
        case 'admin':
            return 'Admin panel';
        case 'staff':
            return 'Staff';
        default:
            return 'Customer area';
    }
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader class="pb-0">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" class="h-14" as-child>
                        <Link :href="dashboard()">
                            <AppLogo :note="area" />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavSections :home="start" :sections="sections" />
        </SidebarContent>

        <SidebarFooter class="border-t">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        as-child
                        tooltip="Visit the store"
                        class="h-9 text-muted-foreground"
                    >
                        <Link :href="home()">
                            <ExternalLink aria-hidden="true" />
                            <span>Visit the store</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
