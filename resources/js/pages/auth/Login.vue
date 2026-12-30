<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import LoginForm from '@/components/LoginForm.vue';
import type { SocialProvider } from '@/types';

defineOptions({
    layout: {
        title: 'Welcome back',
        description: 'Log in to manage your hosting, domains and invoices.',
    },
});

defineProps<{
    status?: string;
    canResetPassword: boolean;
    canUseLink: boolean;
    providers: SocialProvider[];
}>();
</script>

<template>
    <Head title="Log in" />

    <div
        v-if="status"
        class="mb-4 text-center text-sm font-medium text-green-600"
    >
        {{ status }}
    </div>

    <LoginForm
        :providers="providers"
        :can-reset-password="canResetPassword"
        :can-use-link="canUseLink"
    />
</template>
