<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index as services } from '@/routes/services';

/** Who the hosting is for, in a checkout. */
const props = defineProps<{
    errors: Record<string, string | undefined>;
    /** A type in this order that the customer has one of already. */
    heldType: string | null;
}>();

const isGift = ref(props.heldType !== null);
const choices = [
    { value: false, title: 'For me', text: 'It comes in your account' },
    {
        value: true,
        title: 'For someone else',
        text: 'It comes in their account',
    },
];
</script>

<template>
    <fieldset class="rounded-2xl border bg-card p-5 shadow-sm sm:p-6">
        <legend class="float-left mb-4 w-full text-lg font-medium">
            Who is it for?
        </legend>
        <p
            v-if="heldType"
            class="clear-both mb-4 rounded-xl border border-amber-500/30 bg-amber-500/10 p-3 text-sm"
        >
            You already have {{ heldType }}, or an order for it that is not
            paid. Each person can have one.
            <Link
                :href="services()"
                class="font-medium underline underline-offset-4"
                >Upgrade yours</Link
            >
            for more space and bandwidth, or buy this for someone else.
        </p>
        <div class="clear-both grid gap-3 sm:grid-cols-2">
            <label
                v-for="choice in choices"
                :key="choice.title"
                class="flex cursor-pointer items-start gap-3 rounded-2xl border bg-card p-4 text-sm shadow-sm transition-colors hover:bg-muted/50 has-checked:border-primary has-checked:bg-primary/5 has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
            >
                <input
                    v-model="isGift"
                    type="radio"
                    class="mt-0.5 size-4 shrink-0 accent-primary outline-none"
                    :value="choice.value"
                />
                <span>
                    <span class="block font-medium">{{ choice.title }}</span>
                    <span class="block text-xs text-muted-foreground">{{
                        choice.text
                    }}</span>
                </span>
            </label>
        </div>
        <input type="hidden" name="is_gift" :value="isGift ? '1' : '0'" />
        <template v-if="isGift">
            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div class="grid content-start gap-2">
                    <Label for="gift_name">Their name</Label>
                    <Input
                        id="gift_name"
                        name="gift_name"
                        required
                        maxlength="255"
                        autocomplete="off"
                    />
                    <InputError :message="errors.gift_name" />
                </div>
                <div class="grid content-start gap-2">
                    <Label for="gift_email">Their email</Label>
                    <Input
                        id="gift_email"
                        name="gift_email"
                        type="email"
                        required
                        maxlength="255"
                        autocomplete="off"
                    />
                    <InputError :message="errors.gift_email" />
                </div>
            </div>
            <p class="mt-3 text-sm text-pretty text-muted-foreground">
                You pay now. When it is paid they get an email to log in. The
                hosting is theirs: you cannot open it, and the next invoices go
                to them.
            </p>
        </template>
        <InputError class="mt-3" :message="errors.is_gift" />
    </fieldset>
</template>
