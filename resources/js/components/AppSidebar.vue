<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRightLeft,
    ChartNoAxesColumn,
    CircleGauge,
    Gift,
    Globe,
    HardDrive,
    History,
    House,
    LayoutGrid,
    LifeBuoy,
    MessageSquarePlus,
    Package,
    ReceiptText,
    Search,
    Server,
    Settings,
    ShoppingBag,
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
    SidebarRail,
} from '@/components/ui/sidebar';
import { settingPages } from '@/lib/settingPages';
import { dashboard, home, references } from '@/routes';
import { index as activity } from '@/routes/admin/activity';
import { index as coupons } from '@/routes/admin/coupons';
import { index as customers } from '@/routes/admin/customers';
import { index as adminDomains } from '@/routes/admin/domains';
import { index as adminInvoices } from '@/routes/admin/invoices';
import { index as adminOrders } from '@/routes/admin/orders';
import { index as plans } from '@/routes/admin/plans';
import { show as income } from '@/routes/admin/reports';
import { index as servers } from '@/routes/admin/servers';
import { index as adminServices } from '@/routes/admin/services';
import { index as adminTickets } from '@/routes/admin/tickets';
import { index as tlds } from '@/routes/admin/tlds';
import { index as transfers } from '@/routes/admin/transfers';
import { index as domains, search as findDomain } from '@/routes/domains';
import { index as invoices } from '@/routes/invoices';
import { index as orders } from '@/routes/orders';
import { index as resellerOverview, prices } from '@/routes/reseller';
import { index as resellerCustomers } from '@/routes/reseller/customers';
import { index as soldServices } from '@/routes/reseller/services';
import { index as services } from '@/routes/services';
import { create as openTicket, index as tickets } from '@/routes/tickets';
import type { NavMenuItem, NavSection } from '@/types';

const page = usePage();

const start: NavSection = {
    title: 'Overview',
    items: [{ title: 'Dashboard', href: dashboard(), icon: LayoutGrid }],
};

const staffTickets = computed<NavMenuItem>(() => ({
    title: 'All tickets',
    href: adminTickets(),
    icon: LifeBuoy,
    count: page.props.open_tickets ?? undefined,
    countOf: 'wait for an answer',
}));

const myInvoices = computed<NavMenuItem>(() => ({
    title: 'My invoices',
    href: invoices(),
    icon: ReceiptText,
    count: page.props.unpaid_invoices,
    countOf: 'unpaid',
}));

const adminSections = computed<NavSection[]>(() => [
    start,
    {
        title: 'Customers',
        items: [
            { title: 'All customers', href: customers(), icon: Users },
            { title: 'All orders', href: adminOrders(), icon: ShoppingCart },
            {
                title: 'All invoices',
                href: adminInvoices(),
                icon: ReceiptText,
                count: page.props.staff_todo?.invoices,
                countOf: 'with a payment to check',
            },
            {
                title: 'All hosting',
                href: adminServices(),
                icon: HardDrive,
                count: page.props.staff_todo?.services,
                countOf: 'need attention',
            },
            {
                title: 'All domains',
                href: adminDomains(),
                icon: Globe,
                count: page.props.staff_todo?.domains,
                countOf: 'need attention',
            },
            staffTickets.value,
        ],
    },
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
                icon: ArrowRightLeft,
                count: page.props.staff_todo?.transfers,
                countOf: 'need attention',
            },
            { title: 'Income', href: income(), icon: ChartNoAxesColumn },
            { title: 'Activity', href: activity(), icon: History },
            {
                title: 'Settings',
                href: settingPages[0].href,
                icon: Settings,
                alsoFor: settingPages.map((item) => item.href),
            },
        ],
    },
    {
        title: 'My account',
        isClosed: true,
        items: [
            { title: 'My orders', href: orders(), icon: ShoppingCart },
            myInvoices.value,
            { title: 'My hosting', href: services(), icon: HardDrive },
            { title: 'My domains', href: domains(), icon: Globe },
        ],
    },
]);

const resellerSection: NavSection = {
    title: 'Reseller',
    items: [
        {
            title: 'Reseller overview',
            href: resellerOverview(),
            icon: CircleGauge,
        },
        { title: 'My customers', href: resellerCustomers(), icon: Users },
        { title: 'Sold hosting', href: soldServices(), icon: ShoppingBag },
        { title: 'My prices', href: prices(), icon: Tags },
    ],
};

const customerSections = computed<NavSection[]>(() => [
    start,
    ...(typeof page.props.auth.user?.reseller_discount === 'number'
        ? [resellerSection]
        : []),
    {
        title: 'My products',
        items: [
            { title: 'My hosting', href: services(), icon: HardDrive },
            { title: 'My domains', href: domains(), icon: Globe },
        ],
    },
    {
        title: 'Orders and billing',
        items: [
            { title: 'My orders', href: orders(), icon: ShoppingCart },
            myInvoices.value,
            ...(page.props.referral_percent
                ? [{ title: 'References', href: references(), icon: Gift }]
                : []),
        ],
    },
    {
        title: 'Order something new',
        items: [
            {
                title: 'Order hosting',
                href: `${home.url()}#plans`,
                icon: Package,
            },
            ...(page.props.sells_domains
                ? [
                      {
                          title: 'Register a domain',
                          href: findDomain(),
                          icon: Search,
                      },
                  ]
                : []),
        ],
    },
    {
        title: 'Support',
        items: [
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

const sections = computed<NavSection[]>(() => {
    switch (page.props.auth.user?.role) {
        case 'admin':
            return adminSections.value;
        case 'staff':
            return [
                start,
                { title: 'Customers', items: [staffTickets.value] },
                ...customerSections.value.slice(1),
            ];
        default:
            return customerSections.value;
    }
});
</script>

<template>
    <Sidebar collapsible="icon">
        <SidebarHeader
            class="h-16 justify-center border-b border-sidebar-border"
        >
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent class="gap-0 py-2">
            <NavSections :sections="sections" />
        </SidebarContent>

        <SidebarFooter class="border-t border-sidebar-border">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton as-child tooltip="Visit home page">
                        <Link :href="home()">
                            <House aria-hidden="true" />
                            <span>Visit home page</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarFooter>
        <SidebarRail />
    </Sidebar>
    <slot />
</template>
