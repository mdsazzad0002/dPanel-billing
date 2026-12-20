<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import ListToolbar from '@/components/ListToolbar.vue';
import PageLinks from '@/components/PageLinks.vue';
import SoldServiceTable from '@/components/SoldServiceTable.vue';
import { useListQuery } from '@/composables/useListQuery';
import type { ListQuery } from '@/composables/useListQuery';
import { index } from '@/routes/reseller/services';
import type { Paginated } from '@/types/billing';
import type { SoldServiceRow } from '@/types/service';

const props = defineProps<{
    services: Paginated<SoldServiceRow>;
    list: ListQuery;
    counts: Record<string, number>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Sold hosting', href: index() }] },
});

const { isLoading, change, type, sortBy } = useListQuery(
    index.url(),
    () => props.list,
);

const filters = [
    { value: '', label: 'All' },
    { value: 'active', label: 'Active' },
    { value: 'pending', label: 'Being set up' },
    { value: 'suspended', label: 'Suspended' },
    { value: 'terminated', label: 'Closed' },
];
</script>

<template>
    <Head title="Sold hosting" />

    <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <Heading
            title="Sold hosting"
            description="Hosting of your customers, that you pay for"
        />
        <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <ListToolbar
                :filters="filters"
                :counts="counts"
                :filter="list.filter"
                :search="list.search"
                placeholder="Plan or customer"
                :is-loading="isLoading"
                @filter="change({ filter: $event })"
                @search="type"
            />
            <div
                class="overflow-x-auto transition-opacity"
                :class="{ 'opacity-60': isLoading }"
                :aria-busy="isLoading"
            >
                <SoldServiceTable
                    :services="services.data"
                    :list="list"
                    @sort="sortBy"
                />
            </div>
        </div>
        <PageLinks :page="services" />
    </div>
</template>
