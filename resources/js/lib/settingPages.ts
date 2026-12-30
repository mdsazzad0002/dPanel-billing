import {
    AtSign,
    Bot,
    Building2,
    Coins,
    CreditCard,
    Globe,
    LogIn,
    Workflow,
} from '@lucide/vue';
import { edit as ai } from '@/routes/admin/ai-settings';
import { edit as automation } from '@/routes/admin/automation';
import { edit as payments } from '@/routes/admin/billing';
import { index as currencies } from '@/routes/admin/currencies';
import { edit as domains } from '@/routes/admin/domain-settings';
import { index as emails } from '@/routes/admin/emails';
import { edit as login } from '@/routes/admin/login-settings';
import { edit as general } from '@/routes/admin/settings';
import type { SettingPage } from '@/types';

/** The tabs of Settings, and what makes it the current one in the menu. */
export const settingPages: SettingPage[] = [
    {
        title: 'General',
        hint: 'Company, brand, contact',
        href: general(),
        icon: Building2,
    },
    {
        title: 'Payments',
        hint: 'Invoices, tax and gateways',
        href: payments(),
        icon: CreditCard,
    },
    {
        title: 'Currencies',
        hint: 'Main currency and rates',
        href: currencies(),
        icon: Coins,
    },
    {
        title: 'Domains',
        hint: 'Nameservers and registrars',
        href: domains(),
        icon: Globe,
    },
    {
        title: 'Login',
        hint: 'Sign-in and verification',
        href: login(),
        icon: LogIn,
    },
    {
        title: 'Automation',
        hint: 'When hosting is due',
        href: automation(),
        icon: Workflow,
    },
    {
        title: 'AI assistant',
        hint: 'Answers in the live chat',
        href: ai(),
        icon: Bot,
    },
    {
        title: 'Emails',
        hint: 'Messages to customers',
        href: emails(),
        icon: AtSign,
    },
];
