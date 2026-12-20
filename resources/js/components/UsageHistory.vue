<script setup lang="ts">
import { computed, ref } from 'vue';
import UsageChart from '@/components/UsageChart.vue';
import { Button } from '@/components/ui/button';
import { formatDate, formatStorage } from '@/lib/format';
import type { UsageDay, UsageRow } from '@/types/usage';

/** Disk and bandwidth from day to day. */
const props = defineProps<{ days: UsageDay[]; resources: UsageRow[] }>();

const span = ref(30);
const shown = computed(() => {
    const from = new Date();
    from.setHours(0, 0, 0, 0);
    from.setDate(from.getDate() - span.value);

    return props.days.filter(
        (item) => new Date(`${item.day}T00:00:00`) >= from,
    );
});
const range = computed<[number, number]>(() => [
    new Date(`${shown.value[0]?.day}T00:00:00`).getTime(),
    new Date(`${shown.value.at(-1)?.day}T00:00:00`).getTime(),
]);
const charts = computed(() =>
    (
        [
            ['disk', 'Disk'],
            ['bandwidth', 'Bandwidth since the 1st of the month'],
        ] as const
    )
        .map(([key, title]) => ({
            key,
            title,
            limit: props.resources.find((row) => row.key === key)?.limit,
            points: shown.value.flatMap((item) => {
                const value = item[key];

                return value === null ? [] : [{ day: item.day, value }];
            }),
        }))
        .filter((chart) => chart.points.length),
);
</script>

<template>
    <div class="mt-6 border-t pt-5">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <h3 class="font-medium">From day to day</h3>
            <div
                v-if="days.length"
                class="flex gap-1 rounded-lg border p-1"
                role="group"
                aria-label="Period"
            >
                <Button
                    v-for="option in [30, 90]"
                    :key="option"
                    type="button"
                    size="sm"
                    class="h-7"
                    :variant="span === option ? 'secondary' : 'ghost'"
                    :aria-pressed="span === option"
                    @click="span = option"
                    >{{ option }} days</Button
                >
            </div>
        </div>
        <p v-if="!days.length" class="text-sm text-muted-foreground">
            The graph starts when the control panel has measured this hosting
            for the first time.
        </p>
        <p v-else-if="!charts.length" class="text-sm text-muted-foreground">
            Nothing was measured in this period.
        </p>
        <template v-else>
            <div class="grid gap-x-8 gap-y-6 lg:grid-cols-2">
                <UsageChart
                    v-for="chart in charts"
                    :key="chart.key"
                    :title="chart.title"
                    :points="chart.points"
                    :limit="chart.limit"
                    :range="range"
                />
            </div>
            <details class="mt-4 text-sm">
                <summary class="cursor-pointer text-muted-foreground">
                    Show as a table
                </summary>
                <div class="mt-3 max-h-64 overflow-auto rounded-lg border">
                    <table class="w-full text-left tabular-nums">
                        <thead class="border-b text-muted-foreground">
                            <tr>
                                <th class="p-2 font-medium">Day</th>
                                <th class="p-2 text-right font-medium">Disk</th>
                                <th class="p-2 text-right font-medium">
                                    Bandwidth
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="item in shown.toReversed()"
                                :key="item.day"
                                class="border-b last:border-0"
                            >
                                <td class="p-2">
                                    {{ formatDate(`${item.day}T00:00:00`) }}
                                </td>
                                <td
                                    v-for="value in [item.disk, item.bandwidth]"
                                    class="p-2 text-right"
                                >
                                    {{
                                        value === null
                                            ? '–'
                                            : formatStorage(value)
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </details>
        </template>
    </div>
</template>
