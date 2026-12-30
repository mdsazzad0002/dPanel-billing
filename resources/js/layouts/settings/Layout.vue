<script setup lang="ts">
import Heading from '@/components/Heading.vue';
import SettingsNav from '@/components/SettingsNav.vue';
import { ShieldCheck, UserRound } from '@lucide/vue';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { SettingPage } from '@/types';

// The breadcrumbs are for the layout around this one.
defineOptions({ inheritAttrs: false });

const pages: SettingPage[] = [
    {
        title: 'Profile',
        hint: 'You and your billing details',
        href: editProfile(),
        icon: UserRound,
    },
    {
        title: 'Security',
        hint: 'Password and logging in',
        href: editSecurity(),
        icon: ShieldCheck,
    },
];
</script>

<template>
    <div class="mx-auto w-full px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            title="My account"
            description="Your profile, billing details and security"
        />
        <div class="xl:flex xl:items-start xl:gap-8">
            <SettingsNav :pages="pages" />
            <div class="min-w-0 xl:flex-1">
                <slot />
            </div>
        </div>
    </div>
</template>
