<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, onUnmounted } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import LoginForm from '@/components/LoginForm.vue';
import RegisterForm from '@/components/RegisterForm.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { authTab } from '@/lib/authDialog';

const page = usePage();
const options = computed(() => page.props.login_options);
const close = () => (authTab.value = null);

onUnmounted(close);
</script>

<template>
    <Dialog
        v-if="options"
        :open="authTab !== null"
        @update:open="(isOpen) => !isOpen && close()"
    >
        <DialogContent
            class="block max-h-[calc(100dvh-2rem)] overflow-y-auto p-6 sm:max-w-md sm:p-8"
        >
            <div class="mb-6 flex items-center gap-4 pr-6">
                <span
                    class="flex size-12 shrink-0 items-center justify-center rounded-xl border bg-card shadow-sm"
                >
                    <AppLogoIcon class="size-8 fill-current text-primary" />
                </span>
                <div>
                    <DialogTitle class="text-xl font-bold">{{
                        authTab === 'register'
                            ? 'Create an account'
                            : 'Welcome back'
                    }}</DialogTitle>
                    <DialogDescription>{{
                        authTab === 'register'
                            ? 'One account for your hosting and domains.'
                            : `Log in to ${page.props.name}.`
                    }}</DialogDescription>
                </div>
            </div>
            <div class="auth-fields">
                <RegisterForm
                    v-if="authTab === 'register'"
                    :providers="options.providers"
                    :password-rules="options.password_rules"
                    @done="close"
                />
                <LoginForm
                    v-else
                    :providers="options.providers"
                    :can-reset-password="options.can_reset_password"
                    :can-use-link="options.can_use_link"
                    @done="close"
                />
            </div>
        </DialogContent>
    </Dialog>
</template>
