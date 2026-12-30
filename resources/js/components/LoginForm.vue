<script setup lang="ts">
import { Form, Link } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import SocialLogins from '@/components/SocialLogins.vue';
import AuthLink from '@/components/AuthLink.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { create as loginLink } from '@/routes/login/link';
import { request } from '@/routes/password';
import type { SocialProvider } from '@/types';

defineProps<{
    canResetPassword: boolean;
    canUseLink: boolean;
    providers: SocialProvider[];
}>();

const emit = defineEmits<{ done: [] }>();
</script>

<template>
    <SocialLogins :providers="providers" />

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        :options="{ preserveScroll: true }"
        @success="emit('done')"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-5"
    >
        <div class="grid gap-5">
            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    v-focus
                    :tabindex="1"
                    autocomplete="email"
                    placeholder="email@example.com"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <div class="flex items-center justify-between">
                    <Label for="password">Password</Label>
                    <TextLink
                        v-if="canResetPassword"
                        :href="request()"
                        class="text-sm"
                        :tabindex="5"
                    >
                        Forgot your password?
                    </TextLink>
                </div>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    :tabindex="2"
                    autocomplete="current-password"
                    placeholder="Password"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="flex items-center justify-between">
                <Label
                    for="remember"
                    class="flex items-center gap-2 font-normal"
                >
                    <Checkbox id="remember" name="remember" :tabindex="3" />
                    <span>Remember me</span>
                </Label>
            </div>

            <Button
                type="submit"
                class="w-full"
                :tabindex="4"
                :disabled="processing"
                data-test="login-button"
            >
                <Spinner v-if="processing" />
                Log in
            </Button>
            <Button v-if="canUseLink" variant="outline" class="w-full" as-child
                ><Link :href="loginLink()"
                    >Email me a link instead</Link
                ></Button
            >
        </div>

        <!-- @chisel-registration -->
        <div class="text-center text-sm text-muted-foreground">
            Don't have an account?
            <AuthLink
                to="register"
                tabindex="5"
                class="text-foreground underline underline-offset-4"
                >Sign up</AuthLink
            >
        </div>
        <!-- @end-chisel-registration -->
    </Form>
</template>
