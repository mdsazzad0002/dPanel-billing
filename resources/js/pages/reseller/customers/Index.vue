<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { UserPlus, Users } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import ListToolbar from '@/components/ListToolbar.vue';
import PageLinks from '@/components/PageLinks.vue';
import SortHeader from '@/components/SortHeader.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { openRow, useListQuery } from '@/composables/useListQuery';
import type { ListQuery } from '@/composables/useListQuery';
import { formatDate } from '@/lib/format';
import { index, show, store } from '@/routes/reseller/customers';
import type { Paginated } from '@/types/billing';

const props = defineProps<{
    customers: Paginated<{
        id: number;
        name: string;
        email: string;
        services_count: number;
        created_at: string;
    }>;
    list: ListQuery;
    total: number;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'My customers', href: index() }] },
});

const isOpen = ref(false);
const { isLoading, change, type, sortBy } = useListQuery(
    index.url(),
    () => props.list,
);
</script>

<template>
    <Head title="My customers" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <div class="flex flex-wrap items-start justify-between gap-x-4">
            <Heading
                title="My customers"
                description="The people you sell hosting to"
            />
            <Button class="mb-8" @click="isOpen = true"
                ><UserPlus aria-hidden="true" /> Add customer</Button
            >
        </div>

        <div
            v-if="!total"
            class="flex flex-col items-center rounded-2xl border border-dashed bg-card/50 px-6 py-16 text-center"
        >
            <span
                class="flex size-12 items-center justify-center rounded-xl bg-primary/10 text-primary"
            >
                <Users class="size-6" aria-hidden="true" />
            </span>
            <h3 class="mt-4 font-medium">No customers yet</h3>
            <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                Add your first customer, then order hosting for them.
            </p>
        </div>
        <div
            v-else
            class="overflow-hidden rounded-2xl border bg-card shadow-sm"
        >
            <ListToolbar
                :filters="[{ value: '', label: 'All' }]"
                :counts="{ '': total }"
                :filter="list.filter"
                :search="list.search"
                placeholder="Name or email"
                :is-loading="isLoading"
                @filter="change({ filter: $event })"
                @search="type"
            />
            <div
                class="overflow-x-auto transition-opacity"
                :class="{ 'opacity-60': isLoading }"
                :aria-busy="isLoading"
            >
                <table class="w-full text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <SortHeader
                                column="name"
                                :list="list"
                                @sort="sortBy"
                                >Name</SortHeader
                            >
                            <th class="p-3 text-right font-medium">Hosting</th>
                            <SortHeader
                                column="created_at"
                                class="hidden sm:table-cell"
                                :list="list"
                                @sort="sortBy"
                                >Since</SortHeader
                            >
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="customer in customers.data"
                            :key="customer.id"
                            class="cursor-pointer border-b transition-colors last:border-0 hover:bg-muted/50"
                            @click="openRow($event, show.url(customer.id))"
                        >
                            <td class="p-3 wrap-anywhere">
                                <Link
                                    :href="show(customer.id)"
                                    class="font-medium underline-offset-4 hover:underline"
                                    >{{ customer.name }}</Link
                                >
                                <div class="text-xs text-muted-foreground">
                                    {{ customer.email }}
                                </div>
                            </td>
                            <td class="p-3 text-right tabular-nums">
                                {{ customer.services_count }}
                            </td>
                            <td
                                class="hidden p-3 whitespace-nowrap sm:table-cell"
                            >
                                {{ formatDate(customer.created_at) }}
                            </td>
                        </tr>
                        <tr v-if="!customers.data.length">
                            <td
                                colspan="3"
                                class="p-10 text-center text-muted-foreground"
                            >
                                Nothing found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <PageLinks :page="customers" />
    </div>

    <Dialog v-model:open="isOpen">
        <DialogContent>
            <DialogTitle>Add customer</DialogTitle>
            <DialogDescription>
                They get an email from us with your name in it, to choose a
                password.
            </DialogDescription>
            <Form
                v-bind="store.form()"
                class="space-y-5"
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-2">
                    <Label for="name">Name</Label>
                    <Input
                        id="name"
                        name="name"
                        required
                        maxlength="255"
                        autocomplete="off"
                    />
                    <InputError :message="errors.name" />
                </div>
                <div class="grid gap-2">
                    <Label for="email">Email</Label>
                    <Input
                        id="email"
                        name="email"
                        type="email"
                        required
                        maxlength="255"
                        autocomplete="off"
                    />
                    <InputError :message="errors.email" />
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary" type="button"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Button type="submit" :disabled="processing"
                        ><Spinner v-if="processing" /> Add customer</Button
                    >
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
