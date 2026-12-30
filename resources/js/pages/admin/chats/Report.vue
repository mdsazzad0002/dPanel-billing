<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CountBars from '@/components/admin/CountBars.vue';
import PageHeader from '@/components/admin/PageHeader.vue';
import { countryName, formatDateTime } from '@/lib/format';
import { index, report as show, show as showChat } from '@/routes/admin/chats';

type Row = { name: string | null; chats: number };

const props = defineProps<{
    days: number;
    periods: number[];
    report: {
        total: number;
        visitors: number;
        countries_count: number;
        answered: number;
        only_ai: number;
        /** Seconds; null without an answer. */
        median_wait: number | null;
        days: { day: string; chats: number }[];
        countries: Row[];
        devices: Row[];
        browsers: Row[];
        platforms: Row[];
        pages: Row[];
        referrers: Row[];
        addresses: {
            ip: string;
            country: string | null;
            chats: number;
            last_chat: number;
            last_at: string | null;
        }[];
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Live chat', href: index() },
            { title: 'Report', href: show() },
        ],
    },
});

const changePeriod = (event: Event) =>
    router.get(show.url(), {
        days: (event.target as HTMLSelectElement).value,
    });
const card = 'rounded-2xl border bg-card p-4 shadow-sm sm:p-6';

const percent = (part: number, all: number) =>
    all ? `${Math.round((part / all) * 100)}%` : '–';

function duration(seconds: number | null): string {
    if (seconds === null) {
        return '–';
    }

    if (seconds < 60) {
        return `${seconds} sec`;
    }

    return seconds < 3600
        ? `${Math.round(seconds / 60)} min`
        : `${(seconds / 3600).toFixed(1)} h`;
}

const numbers = computed(() => [
    {
        label: 'Chats',
        value: props.report.total,
        note: `${props.report.visitors} not logged in`,
    },
    {
        label: 'Countries',
        value: props.report.countries_count,
        note: props.report.countries[0]?.name
            ? `Most from ${countryName(props.report.countries[0].name)}`
            : 'None known',
    },
    {
        label: 'Answered',
        value: percent(props.report.answered, props.report.total),
        note: `Half within ${duration(props.report.median_wait)}`,
    },
    {
        label: 'Answered by the AI alone',
        value: percent(props.report.only_ai, props.report.total),
        note: `${props.report.only_ai} of ${props.report.total} chats`,
    },
]);

const named = (rows: Row[]) =>
    rows.map((row) => ({ name: row.name ?? 'Unknown', chats: row.chats }));
const lists = computed(() => [
    {
        title: 'Countries',
        rows: props.report.countries.map((row) => ({
            name: countryName(row.name) || 'Unknown',
            chats: row.chats,
        })),
    },
    { title: 'Page where the chat began', rows: named(props.report.pages) },
    {
        title: 'Devices',
        rows: named(props.report.devices).map((row) => ({
            ...row,
            name: row.name[0].toUpperCase() + row.name.slice(1),
        })),
    },
    { title: 'Browsers', rows: named(props.report.browsers) },
    { title: 'Systems', rows: named(props.report.platforms) },
    { title: 'Came from website', rows: named(props.report.referrers) },
]);

const active = ref<number | null>(null);
const most = computed(() =>
    Math.max(1, ...props.report.days.map((day) => day.chats)),
);
// The day alone: with a time zone it could become the day before.
const dayName = (day: string) =>
    new Date(`${day}T00:00:00`).toLocaleDateString(undefined, {
        dateStyle: 'medium',
    });
</script>

<template>
    <Head title="Live chat report" />

    <div class="mx-auto w-full space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <PageHeader
            title="Live chat report"
            description="Who chats with you, from where, and how fast they get an answer."
        >
            <select
                aria-label="Period"
                class="h-9 rounded-lg border border-input bg-card px-3 text-sm shadow-xs dark:bg-input/30"
                :value="days"
                @change="changePeriod"
            >
                <option v-for="item in periods" :key="item" :value="item">
                    Last {{ item }} days
                </option>
            </select>
        </PageHeader>

        <dl class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            <div v-for="item in numbers" :key="item.label" :class="card">
                <dt class="text-sm text-muted-foreground">{{ item.label }}</dt>
                <dd class="mt-1 text-2xl font-bold tabular-nums">
                    {{ item.value }}
                </dd>
                <dd class="mt-1 text-xs text-muted-foreground">
                    {{ item.note }}
                </dd>
            </div>
        </dl>

        <section :class="card">
            <div class="flex flex-wrap justify-between gap-x-4">
                <h2 class="font-semibold">Chats per day</h2>
                <p class="h-5 text-sm tabular-nums" aria-hidden="true">
                    <template v-if="active !== null"
                        ><span class="text-muted-foreground">{{
                            dayName(report.days[active].day)
                        }}</span>
                        <strong class="ml-2">{{
                            report.days[active].chats
                        }}</strong></template
                    >
                    <span v-else class="text-muted-foreground"
                        >Most in a day:
                        {{ Math.max(...report.days.map((d) => d.chats)) }}</span
                    >
                </p>
            </div>
            <div
                class="mt-4 flex h-36 items-end border-b"
                role="img"
                :aria-label="`${report.total} chats in ${days} days`"
                @mouseleave="active = null"
            >
                <div
                    v-for="(day, place) in report.days"
                    :key="day.day"
                    class="flex h-full min-w-0 flex-1 items-end justify-center"
                    :class="{ 'bg-muted/60': active === place }"
                    @mouseenter="active = place"
                >
                    <div
                        class="w-4/5 max-w-8 rounded-t bg-primary"
                        :style="{ height: `${(day.chats / most) * 100}%` }"
                    ></div>
                </div>
            </div>
            <div
                class="mt-1.5 flex justify-between text-xs text-muted-foreground"
            >
                <span>{{ dayName(report.days[0].day) }}</span>
                <span>{{
                    dayName(report.days[report.days.length - 1].day)
                }}</span>
            </div>
        </section>

        <div class="grid items-start gap-6 lg:grid-cols-2">
            <CountBars
                v-for="list in lists"
                :key="list.title"
                :title="list.title"
                :rows="list.rows"
                :total="report.total"
            />
        </div>

        <section :class="card">
            <h2 class="font-semibold">IP addresses</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                The ones with the most chats. Many people can share one address,
                and it is removed a year after the last message.
            </p>
            <p
                v-if="!report.addresses.length"
                class="mt-3 text-sm text-muted-foreground"
            >
                Nothing yet.
            </p>
            <div v-else class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b text-muted-foreground">
                        <tr>
                            <th class="py-2 pr-4 font-medium">Address</th>
                            <th class="py-2 pr-4 font-medium">Country</th>
                            <th class="py-2 pr-4 text-right font-medium">
                                Chats
                            </th>
                            <th class="py-2 pr-4 font-medium">Last message</th>
                            <th class="py-2 font-medium">
                                <span class="sr-only">Chat</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in report.addresses"
                            :key="row.ip"
                            class="border-b last:border-0"
                        >
                            <td class="py-2.5 pr-4 font-mono text-xs">
                                {{ row.ip }}
                            </td>
                            <td class="py-2.5 pr-4">
                                {{ countryName(row.country) || 'Unknown' }}
                            </td>
                            <td class="py-2.5 pr-4 text-right tabular-nums">
                                {{ row.chats }}
                            </td>
                            <td class="py-2.5 pr-4 whitespace-nowrap">
                                {{ formatDateTime(row.last_at) }}
                            </td>
                            <td class="py-2.5 text-right whitespace-nowrap">
                                <Link
                                    :href="showChat(row.last_chat)"
                                    class="font-medium text-primary hover:underline"
                                    >Last chat</Link
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
