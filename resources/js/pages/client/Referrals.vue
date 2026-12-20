<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { useClipboard } from '@vueuse/core';
import { Check, Copy, Gift } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import PageLinks from '@/components/PageLinks.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate, formatMoney } from '@/lib/format';
import { references } from '@/routes';
import type { Paginated } from '@/types/billing';

const props = defineProps<{
    link: string;
    /** Of the first order, as credit; 0 when it is off. */
    percent: number;
    /** By currency. */
    credit: Record<string, number>;
    people: Paginated<{
        id: number;
        name: string;
        has_ordered: boolean;
        created_at: string;
    }>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'References', href: references() }] },
});

// Also without https, as on a test system.
const { copy, copied } = useClipboard({ legacy: true });
</script>

<template>
    <Head title="References" />

    <div
        class="mx-auto w-full max-w-5xl space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8"
    >
        <Heading title="References" description="The people you sent to us" />
        <section
            class="rounded-2xl border bg-card p-5 text-sm shadow-sm sm:p-6"
        >
            <div class="flex items-start gap-4">
                <span
                    class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                    ><Gift class="size-5" aria-hidden="true"
                /></span>
                <p class="text-pretty">
                    <template v-if="percent"
                        >Send your link to a friend. When they register with it
                        and pay their first order, you get
                        <strong>{{ percent }}%</strong> of it as credit, without
                        tax. You can pay invoices with credit.</template
                    >
                    <template v-else
                        >Send your link to a friend. We see that they came from
                        you. There is no reward at the moment.</template
                    >
                </p>
            </div>
            <div class="mt-5 grid gap-2">
                <Label for="link">Your link</Label>
                <div class="flex gap-2">
                    <Input
                        id="link"
                        :model-value="link"
                        readonly
                        @focus="($event.target as HTMLInputElement).select()"
                    />
                    <Button type="button" @click="copy(props.link)">
                        <component
                            :is="copied ? Check : Copy"
                            aria-hidden="true"
                        />
                        <span aria-live="polite">{{
                            copied ? 'Copied' : 'Copy'
                        }}</span>
                    </Button>
                </div>
            </div>
            <p class="mt-5 border-t pt-4 text-muted-foreground">
                Your credit now:
                <span class="font-medium text-foreground">{{
                    Object.entries(credit)
                        .map(([code, amount]) => formatMoney(amount, code))
                        .join(', ') || 'none'
                }}</span>
            </p>
        </section>

        <section class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <h2 class="border-b p-4 font-medium">Who came with your link</h2>
            <p
                v-if="!people.data.length"
                class="p-10 text-center text-sm text-muted-foreground"
            >
                Nobody yet.
            </p>
            <ul v-else class="divide-y text-sm">
                <li
                    v-for="person in people.data"
                    :key="person.id"
                    class="flex flex-wrap justify-between gap-x-4 gap-y-1 p-4"
                >
                    <span class="min-w-0 font-medium wrap-anywhere">{{
                        person.name
                    }}</span>
                    <span class="text-muted-foreground"
                        >{{
                            person.has_ordered
                                ? 'Has ordered'
                                : 'No order paid yet'
                        }}, since {{ formatDate(person.created_at) }}</span
                    >
                </li>
            </ul>
        </section>
        <PageLinks :page="people" />
    </div>
</template>
