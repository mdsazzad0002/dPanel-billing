<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
/* @chisel-email-verification */
import { Link } from '@inertiajs/vue3';
/* @end-chisel-email-verification */
import { BadgeCheck, CalendarDays, Mail, Phone, UserRound } from '@lucide/vue';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import BillingFields from '@/components/BillingFields.vue';
import FormSection from '@/components/admin/FormSection.vue';
import StatusPill from '@/components/StatusPill.vue';
import InputError from '@/components/InputError.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TextLink from '@/components/TextLink.vue';
import { getInitials } from '@/composables/useInitials';
import { formatDate, genderLabel } from '@/lib/format';
import type { DengrwebDetails } from '@/types';
import { edit as editPhone } from '@/routes/phone';
import { edit } from '@/routes/profile';
/* @chisel-email-verification */
import { send } from '@/routes/verification';
/* @end-chisel-email-verification */

const props = defineProps<{
    mustVerifyEmail: boolean;
    canVerifyPhone: boolean;
    dengrweb: DengrwebDetails | null;
    profile: Record<string, string | null> | null;
    countries: string[];
    status?: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Profile settings',
                href: edit(),
            },
        ],
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const role = computed(
    () =>
        ({ admin: 'Administrator', staff: 'Staff', client: 'Customer' })[
            user.value.role
        ],
);
const facts = computed(() => [
    {
        label: 'Email',
        value: user.value.email,
        icon: Mail,
        verified: Boolean(user.value.email_verified_at),
    },
    {
        label: 'Phone',
        value: user.value.phone ?? props.dengrweb?.phone ?? 'Not added',
        icon: Phone,
        verified: Boolean(user.value.phone),
    },
    {
        label: 'Gender',
        value: genderLabel(props.dengrweb?.gender) ?? 'Not added',
        icon: UserRound,
    },
    {
        label: 'Member since',
        value: formatDate(user.value.created_at),
        icon: CalendarDays,
    },
]);
</script>

<template>
    <Head title="Profile settings" />

    <h1 class="sr-only">Profile settings</h1>

    <div class="space-y-6">
        <section
            class="overflow-hidden rounded-2xl border bg-card shadow-sm"
            aria-label="Your profile"
        >
            <div class="bg-ink relative h-32 sm:h-40" aria-hidden="true">
                <div
                    class="absolute inset-0 [background-image:radial-gradient(circle_at_85%_0%,var(--primary),transparent_60%),radial-gradient(circle_at_10%_120%,var(--primary),transparent_45%)] opacity-70"
                ></div>
                <div
                    class="absolute inset-0 [background-image:linear-gradient(to_right,rgb(255_255_255/0.08)_1px,transparent_1px),linear-gradient(to_bottom,rgb(255_255_255/0.08)_1px,transparent_1px)] [mask-image:linear-gradient(to_left,black,transparent_75%)] [background-size:32px_32px]"
                ></div>
            </div>
            <div class="px-5 pb-6 sm:px-8">
                <div
                    class="flex flex-col gap-4 sm:flex-row sm:items-end sm:gap-6"
                >
                    <Avatar
                        class="relative -mt-14 size-28 shrink-0 shadow-lg ring-4 ring-card sm:-mt-16 sm:size-32"
                    >
                        <AvatarImage
                            v-if="dengrweb?.avatar"
                            :src="dengrweb.avatar"
                            alt="Your picture"
                            referrer-policy="no-referrer"
                        />
                        <AvatarFallback
                            class="bg-primary text-4xl font-semibold text-primary-foreground"
                            >{{ getInitials(user.name) }}</AvatarFallback
                        >
                    </Avatar>
                    <div class="min-w-0 flex-1 sm:pt-4">
                        <div
                            class="flex flex-wrap items-center gap-x-3 gap-y-1"
                        >
                            <p
                                class="text-2xl font-bold tracking-tight wrap-anywhere sm:text-[1.75rem]"
                            >
                                {{ user.name }}
                            </p>
                            <StatusPill
                                :tone="user.role === 'client' ? 'green' : 'sky'"
                                >{{ role }}</StatusPill
                            >
                        </div>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{
                                dengrweb
                                    ? 'Your picture, phone and gender come from Dengrweb Accounts. Change them there; they are updated here at your next login with it.'
                                    : 'Your details, for your account and your invoices.'
                            }}
                        </p>
                    </div>
                </div>
                <dl
                    class="mt-6 grid gap-3 min-[1700px]:grid-cols-4 sm:grid-cols-2"
                >
                    <div
                        v-for="fact in facts"
                        :key="fact.label"
                        class="flex items-center gap-3 rounded-xl border bg-background/60 p-3.5"
                    >
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                        >
                            <component
                                :is="fact.icon"
                                class="size-5"
                                aria-hidden="true"
                            />
                        </span>
                        <div class="min-w-0">
                            <dt class="text-xs text-muted-foreground">
                                {{ fact.label }}
                            </dt>
                            <dd
                                class="flex items-center gap-1.5 text-sm font-semibold"
                            >
                                <span class="truncate" :title="fact.value">{{
                                    fact.value
                                }}</span>
                                <template v-if="fact.verified">
                                    <BadgeCheck
                                        class="size-4 shrink-0 text-emerald-600 dark:text-emerald-400"
                                        aria-hidden="true"
                                    />
                                    <span class="sr-only">Verified</span>
                                </template>
                            </dd>
                        </div>
                    </div>
                </dl>
            </div>
        </section>

        <Form
            v-bind="ProfileController.update.form()"
            v-slot="{ errors, processing }"
        >
            <FormSection
                title="Personal details"
                description="Your name, and the email address you log in with."
            >
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="name">Name</Label>
                        <Input
                            id="name"
                            name="name"
                            :default-value="user.name"
                            required
                            autocomplete="name"
                            placeholder="Full name"
                        />
                        <InputError :message="errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="email">Email address</Label>
                        <Input
                            id="email"
                            type="email"
                            name="email"
                            :default-value="user.email"
                            required
                            autocomplete="username"
                            placeholder="Email address"
                        />
                        <InputError :message="errors.email" />
                    </div>
                </div>

                <!-- @chisel-email-verification -->
                <div v-if="mustVerifyEmail && !user.email_verified_at">
                    <p class="text-sm text-muted-foreground">
                        Your email address is unverified.
                        <Link
                            :href="send()"
                            as="button"
                            class="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                        >
                            Click here to re-send the verification email.
                        </Link>
                    </p>

                    <div
                        v-if="status === 'verification-link-sent'"
                        class="mt-2 text-sm font-medium text-green-600"
                    >
                        A new verification link has been sent to your email
                        address.
                    </div>
                </div>
                <!-- @end-chisel-email-verification -->

                <p v-if="canVerifyPhone" class="text-sm text-muted-foreground">
                    {{
                        user.phone
                            ? `Verified phone: ${user.phone}.`
                            : 'No verified phone number.'
                    }}
                    <TextLink :href="editPhone()">{{
                        user.phone ? 'Change it' : 'Verify your phone'
                    }}</TextLink>
                </p>

                <div class="flex justify-end">
                    <Button
                        :disabled="processing"
                        data-test="update-profile-button"
                        >Save</Button
                    >
                </div>
            </FormSection>
        </Form>

        <Form
            v-bind="ProfileController.updateBilling.form()"
            :options="{ preserveScroll: true }"
            v-slot="{ errors, processing }"
        >
            <FormSection
                title="Billing details"
                description="Used on your next invoices. Invoices you already have do not change."
            >
                <BillingFields
                    :profile="profile"
                    :countries="countries"
                    :errors="errors"
                />
                <div class="flex justify-end">
                    <Button
                        :disabled="processing"
                        data-test="update-billing-button"
                        >Save billing details</Button
                    >
                </div>
            </FormSection>
        </Form>
    </div>
</template>
