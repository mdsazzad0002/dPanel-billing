<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import RegisterForm from '@/components/RegisterForm.vue';
import type { SocialProvider } from '@/types';

defineProps<{
    passwordRules: string;
    providers: SocialProvider[];
}>();

defineOptions({
    layout: {
        title: 'Create an account',
        description: 'One account for your hosting, domains and invoices.',
    },
});
</script>

<template>
    <Head title="Register" />

    <RegisterForm :providers="providers" :password-rules="passwordRules" />
</template>
