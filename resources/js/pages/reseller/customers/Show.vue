<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import InputError from '@/components/InputError.vue';
import SoldServiceTable from '@/components/SoldServiceTable.vue';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { index, invite } from '@/routes/reseller/customers';
import { create as order } from '@/routes/reseller/orders';
import type { SoldServiceRow } from '@/types/service';

defineProps<{
    customer: {
        id: number;
        name: string;
        email: string;
        /** They chose a password. */
        has_login: boolean;
        created_at: string;
    };
    services: SoldServiceRow[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'My customers', href: index() }] },
});
const page = usePage();
</script>

<template>
    <Head :title="customer.name" />

    <div
        class="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8"
    >
        <PageHeader
            :title="customer.name"
            :description="`${customer.email}, since ${formatDate(customer.created_at)}`"
        >
            <Button as-child
                ><Link :href="order(customer.id)"
                    ><Plus aria-hidden="true" /> Order hosting</Link
                ></Button
            >
        </PageHeader>
        <InputError role="alert" :message="page.props.errors.invite" />

        <div
            v-if="!customer.has_login"
            class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-sky-500/30 bg-sky-500/10 p-4 text-sm"
        >
            <p>
                {{ customer.name }} has not chosen a password yet. You can order
                hosting already.
            </p>
            <Form v-bind="invite.form(customer.id)" v-slot="{ processing }">
                <Button
                    type="submit"
                    variant="outline"
                    size="sm"
                    :disabled="processing"
                    >Send the email again</Button
                >
            </Form>
        </div>

        <section class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <h2 class="border-b p-4 font-medium">Hosting</h2>
            <div class="overflow-x-auto">
                <SoldServiceTable :services="services" hide-customer>
                    <template #empty
                        >No hosting yet. It appears here once it is
                        paid.</template
                    >
                </SoldServiceTable>
            </div>
        </section>
    </div>
</template>
