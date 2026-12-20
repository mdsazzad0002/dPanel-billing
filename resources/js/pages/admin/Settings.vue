<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import SettingController from '@/actions/App/Http/Controllers/Admin/SettingController';
import FormSection from '@/components/admin/FormSection.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/admin/settings';

const props = defineProps<{
    settings: {
        company_name: string;
        tagline: string | null;
        alert_email: string | null;
        support_email: string | null;
        support_phone: string | null;
        primary_color: string | null;
        one_per_type: boolean;
        referral_percent: number;
    };
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Settings', href: edit() }] },
});

const page = usePage();
const color = ref(props.settings.primary_color ?? '');
</script>

<template>
    <Head title="System settings" />

    <Form
        v-bind="SettingController.update.form()"
        class="space-y-6"
        :reset-on-success="['logo', 'remove_logo']"
        v-slot="{ errors, processing }"
    >
        <FormSection
            title="Company"
            description="The name is on the store, on invoices and in emails."
        >
            <div class="grid gap-2">
                <Label for="company_name">Company name</Label>
                <Input
                    id="company_name"
                    name="company_name"
                    :default-value="settings.company_name"
                    required
                />
                <InputError :message="errors.company_name" />
            </div>
            <div class="grid gap-2">
                <Label for="tagline">Headline of the store</Label>
                <Input
                    id="tagline"
                    name="tagline"
                    :default-value="settings.tagline ?? undefined"
                    placeholder="Hosting plans"
                    maxlength="200"
                />
                <InputError :message="errors.tagline" />
            </div>
        </FormSection>
        <FormSection
            title="Brand"
            description="Your logo and colour, in the store and in this panel."
        >
            <div class="grid gap-2">
                <Label for="logo">Logo</Label>
                <img
                    v-if="page.props.brand.logo"
                    :src="page.props.brand.logo"
                    alt="Current logo"
                    class="h-16 w-fit max-w-full rounded-md border object-contain p-2"
                />
                <Input
                    id="logo"
                    name="logo"
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                />
                <p class="text-sm text-muted-foreground">
                    PNG, JPG or WebP, at most 1 MB. A square one fits best.
                </p>
                <label
                    v-if="page.props.brand.logo"
                    class="flex items-center gap-2 text-sm"
                >
                    <input
                        type="checkbox"
                        name="remove_logo"
                        value="1"
                        class="size-4 accent-primary"
                    />
                    Remove the current logo
                </label>
                <InputError :message="errors.logo" />
            </div>
            <div class="grid gap-2">
                <Label for="primary_color">Brand colour</Label>
                <div class="flex items-center gap-2">
                    <input
                        type="color"
                        aria-label="Pick a brand colour"
                        class="h-9 w-12 rounded-md border"
                        :value="color || '#171717'"
                        @input="
                            color = ($event.target as HTMLInputElement).value
                        "
                    />
                    <Input
                        id="primary_color"
                        v-model="color"
                        name="primary_color"
                        class="w-32"
                        placeholder="Default"
                    />
                    <Button
                        v-if="color"
                        type="button"
                        variant="ghost"
                        @click="color = ''"
                        >Use the default</Button
                    >
                </div>
                <InputError :message="errors.primary_color" />
            </div>
        </FormSection>
        <FormSection
            title="Contact"
            description="Support shows at the top and bottom of the store."
        >
            <div class="grid gap-5 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="support_email">Support email (optional)</Label>
                    <Input
                        id="support_email"
                        name="support_email"
                        type="email"
                        :default-value="settings.support_email ?? undefined"
                        maxlength="255"
                    />
                    <InputError :message="errors.support_email" />
                </div>
                <div class="grid gap-2">
                    <Label for="support_phone">Support phone (optional)</Label>
                    <Input
                        id="support_phone"
                        name="support_phone"
                        type="tel"
                        :default-value="settings.support_phone ?? undefined"
                        maxlength="30"
                    />
                    <InputError :message="errors.support_phone" />
                </div>
            </div>
            <div class="grid gap-2">
                <Label for="alert_email">Server alerts go to</Label>
                <Input
                    id="alert_email"
                    name="alert_email"
                    type="email"
                    :default-value="settings.alert_email ?? undefined"
                    placeholder="Every administrator"
                />
                <InputError :message="errors.alert_email" />
            </div>
        </FormSection>
        <FormSection
            title="Selling"
            description="What one person can order, and a thank-you for new customers."
        >
            <div class="grid gap-2">
                <label class="flex items-start gap-3 text-sm">
                    <input type="hidden" name="one_per_type" value="0" />
                    <input
                        type="checkbox"
                        name="one_per_type"
                        value="1"
                        :checked="settings.one_per_type"
                        class="mt-0.5 size-4 accent-primary"
                    />
                    <span
                        >One package of each type for each person
                        <span class="block text-muted-foreground"
                            >Who wants more upgrades it, or buys one for someone
                            else. The type is the category of the plan.</span
                        ></span
                    >
                </label>
                <InputError :message="errors.one_per_type" />
            </div>
            <div class="grid gap-2">
                <Label for="referral_percent">Reward for a reference (%)</Label>
                <Input
                    id="referral_percent"
                    name="referral_percent"
                    type="number"
                    min="0"
                    max="50"
                    required
                    class="w-28"
                    :default-value="settings.referral_percent"
                />
                <p class="text-sm text-muted-foreground">
                    Of the first paid order of a new customer, without tax, as
                    credit for the customer who sent them. 0 turns it off.
                </p>
                <InputError :message="errors.referral_percent" />
            </div>
        </FormSection>
        <div class="flex justify-end">
            <Button type="submit" :disabled="processing">Save</Button>
        </div>
    </Form>
</template>
