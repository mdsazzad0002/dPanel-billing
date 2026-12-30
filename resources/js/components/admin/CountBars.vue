<script setup lang="ts">
import { computed } from 'vue';

/** Names with a bar for how often each one counts, the most first. */
const props = defineProps<{
    title: string;
    rows: { name: string; chats: number }[];
    /** All of them, also those that are not in the rows. */
    total: number;
}>();

const most = computed(() => Math.max(1, ...props.rows.map((row) => row.chats)));
const percent = (chats: number) =>
    `${Math.round((chats / Math.max(1, props.total)) * 100)}%`;
</script>

<template>
    <section class="rounded-2xl border bg-card p-4 shadow-sm sm:p-6">
        <h2 class="font-semibold">{{ title }}</h2>
        <p v-if="!rows.length" class="mt-3 text-sm text-muted-foreground">
            Nothing yet.
        </p>
        <ul class="mt-4 space-y-3">
            <li v-for="row in rows" :key="row.name" class="text-sm">
                <div class="flex justify-between gap-4">
                    <span class="truncate" :title="row.name">{{
                        row.name
                    }}</span>
                    <span class="shrink-0 tabular-nums"
                        ><span class="font-semibold">{{ row.chats }}</span>
                        <span class="ml-1.5 text-muted-foreground">{{
                            percent(row.chats)
                        }}</span></span
                    >
                </div>
                <div
                    class="mt-1.5 h-1.5 rounded-full bg-muted"
                    aria-hidden="true"
                >
                    <div
                        class="h-full rounded-full bg-primary"
                        :style="{ width: `${(row.chats / most) * 100}%` }"
                    ></div>
                </div>
            </li>
        </ul>
    </section>
</template>
