<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import ConnectedAccounts from '@/components/ConnectedAccounts.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/security';
import { confirm } from '@/routes/social';
import type { SocialProvider } from '@/types';
/* @chisel-2fa */
import type { Props as ManageTwoFactorProps } from '@/components/ManageTwoFactor.vue';
import ManageTwoFactor from '@/components/ManageTwoFactor.vue';
/* @end-chisel-2fa */

// oxfmt-ignore
type Props = {
    passwordRules: string;
    hasPassword: boolean;
    /** Not when they have none, or just logged in again at a provider. */
    needsCurrentPassword: boolean;
    confirmingProviders: SocialProvider[];
    providers: SocialProvider[];
    connected: string[];
} /* @chisel-2fa */ &
    ManageTwoFactorProps; /* @end-chisel-2fa */

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Security settings',
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Security settings" />

    <h1 class="sr-only">Security settings</h1>

    <div class="space-y-6">
        <section
            class="space-y-6 rounded-2xl border bg-card p-5 shadow-sm sm:p-6"
        >
            <Heading
                variant="small"
                :title="
                    needsCurrentPassword
                        ? 'Update password'
                        : 'Set a new password'
                "
                :description="
                    needsCurrentPassword
                        ? 'Ensure your account is using a long, random password to stay secure'
                        : hasPassword
                          ? 'You confirmed who you are, so your old password is not needed'
                          : 'With a password you can also log in with your email address'
                "
            />

            <Form
                v-bind="SecurityController.update.form()"
                :options="{
                    preserveScroll: true,
                }"
                reset-on-success
                :reset-on-error="[
                    'password',
                    'password_confirmation',
                    'current_password',
                ]"
                class="max-w-xl space-y-6"
                v-slot="{ errors, processing }"
            >
                <div v-if="needsCurrentPassword" class="grid gap-2">
                    <Label for="current_password">Current password</Label>
                    <PasswordInput
                        id="current_password"
                        name="current_password"
                        class="mt-1 block w-full"
                        autocomplete="current-password"
                        placeholder="Current password"
                    />
                    <p
                        v-for="provider in confirmingProviders"
                        :key="provider.key"
                        class="text-sm text-muted-foreground"
                    >
                        Don't know it?
                        <!-- Not an Inertia link: it leaves the site. -->
                        <a
                            :href="confirm.url(provider.key)"
                            class="text-foreground underline underline-offset-4"
                            >Log in again with {{ provider.label }}</a
                        >
                        and set a new one.
                    </p>
                </div>
                <InputError :message="errors.current_password" />

                <div class="grid gap-2">
                    <Label for="password">New password</Label>
                    <PasswordInput
                        id="password"
                        name="password"
                        class="mt-1 block w-full"
                        autocomplete="new-password"
                        placeholder="New password"
                        :passwordrules="props.passwordRules"
                    />
                    <InputError :message="errors.password" />
                </div>

                <div class="grid gap-2">
                    <Label for="password_confirmation">Confirm password</Label>
                    <PasswordInput
                        id="password_confirmation"
                        name="password_confirmation"
                        class="mt-1 block w-full"
                        autocomplete="new-password"
                        placeholder="Confirm password"
                        :passwordrules="props.passwordRules"
                    />
                    <InputError :message="errors.password_confirmation" />
                </div>

                <div class="flex items-center gap-4">
                    <Button
                        :disabled="processing"
                        data-test="update-password-button"
                    >
                        Save
                    </Button>
                </div>
            </Form>
        </section>

        <ConnectedAccounts
            class="rounded-2xl border bg-card p-5 shadow-sm sm:p-6"
            :providers="providers"
            :connected="connected"
        />

        <!-- @chisel-2fa -->
        <ManageTwoFactor
            class="rounded-2xl border bg-card p-5 shadow-sm sm:p-6"
            :canManageTwoFactor="canManageTwoFactor"
            :requiresConfirmation="requiresConfirmation"
            :twoFactorEnabled="twoFactorEnabled"
        />
        <!-- @end-chisel-2fa -->
    </div>
</template>
