<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ServiceStatusBadge from '@/components/ServiceStatusBadge.vue';
import SortHeader from '@/components/SortHeader.vue';
import { openRow } from '@/composables/useListQuery';
import type { ListQuery } from '@/composables/useListQuery';
import { cycleLabels, formatDate, formatMoney } from '@/lib/format';
import { show } from '@/routes/reseller/services';
import type { SoldServiceRow } from '@/types/service';

/** Hosting that a reseller pays for. */
defineProps<{
    services: SoldServiceRow[];
    /** The columns can be sorted. */
    list?: ListQuery;
    hideCustomer?: boolean;
}>();
const emit = defineEmits<{ sort: [column: string] }>();
</script>

<template>
    <table class="w-full text-left text-sm">
        <thead class="border-b text-muted-foreground">
            <tr>
                <SortHeader
                    v-if="list"
                    column="plan_name"
                    :list="list"
                    @sort="emit('sort', $event)"
                    >Plan</SortHeader
                >
                <th v-else class="p-3 font-medium">Plan</th>
                <th class="hidden p-3 text-right font-medium sm:table-cell">
                    You pay
                </th>
                <th class="hidden p-3 text-right font-medium sm:table-cell">
                    Customer pays
                </th>
                <SortHeader
                    v-if="list"
                    column="next_due_at"
                    class="hidden md:table-cell"
                    :list="list"
                    @sort="emit('sort', $event)"
                    >Next due date</SortHeader
                >
                <th v-else class="hidden p-3 font-medium md:table-cell">
                    Next due date
                </th>
                <th class="p-3 font-medium">Status</th>
            </tr>
        </thead>
        <tbody>
            <tr
                v-for="service in services"
                :key="service.id"
                class="cursor-pointer border-b transition-colors last:border-0 hover:bg-muted/50"
                @click="openRow($event, show.url(service.id))"
            >
                <td class="p-3 wrap-anywhere">
                    <Link
                        :href="show(service.id)"
                        class="font-medium underline-offset-4 hover:underline"
                        >{{ service.plan_name }}
                        <span class="font-normal text-muted-foreground"
                            >#{{ service.id }}</span
                        ></Link
                    >
                    <div
                        v-if="!hideCustomer"
                        class="text-xs text-muted-foreground"
                    >
                        {{ service.customer.name }}
                    </div>
                </td>
                <td
                    class="hidden p-3 text-right whitespace-nowrap tabular-nums sm:table-cell"
                >
                    {{ formatMoney(service.amount, service.currency) }}
                    <span class="block text-xs text-muted-foreground">{{
                        cycleLabels[service.cycle]
                    }}</span>
                </td>
                <td
                    class="hidden p-3 text-right whitespace-nowrap tabular-nums sm:table-cell"
                >
                    {{
                        service.resale_amount === null
                            ? 'Not set'
                            : formatMoney(
                                  service.resale_amount,
                                  service.currency,
                              )
                    }}
                </td>
                <td
                    class="hidden p-3 whitespace-nowrap tabular-nums md:table-cell"
                >
                    {{
                        service.status === 'terminated'
                            ? '–'
                            : formatDate(service.next_due_at)
                    }}
                </td>
                <td class="p-3">
                    <ServiceStatusBadge :status="service.status" for-customer />
                </td>
            </tr>
            <tr v-if="!services.length">
                <td colspan="5" class="p-10 text-center text-muted-foreground">
                    <slot name="empty">Nothing found.</slot>
                </td>
            </tr>
        </tbody>
    </table>
</template>
