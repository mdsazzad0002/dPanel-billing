<script setup lang="ts">
import { useElementSize } from '@vueuse/core';
import { computed, ref, useId } from 'vue';
import { formatDate, formatStorage } from '@/lib/format';

/** What was used on each day, as one line. A day without a figure is left out. */
const props = defineProps<{
    title: string;
    points: { day: string; value: number }[];
    /** In MB; null without one, undefined when it is not known now. */
    limit: number | null | undefined;
    /** The first and the last day, as milliseconds. */
    range: [number, number];
}>();

const HEIGHT = 190;
const pad = { top: 18, right: 14, bottom: 24, left: 58 };
const box = ref<HTMLElement | null>(null);
const { width } = useElementSize(box);
const active = ref<number | null>(null);
const titleId = useId();

const time = (day: string) => new Date(`${day}T00:00:00`).getTime();
const last = computed(() => props.points.at(-1));
const most = computed(() =>
    Math.max(0, ...props.points.map((item) => item.value)),
);
// Far below the limit the line would lie flat on the bottom, so then the limit is only written.
const showsLimit = computed(
    () => !!props.limit && most.value >= props.limit * 0.4,
);
/** Steps of 1, 2, 2.5 or 5, counted in GB from 1 GB on, so the labels are whole. */
const step = computed(() => {
    const top = Math.max(most.value, showsLimit.value ? (props.limit ?? 0) : 0);
    const unit = top >= 2048 ? 1024 : 1;
    const raw = Math.max(top / unit, 4) / 3;
    const size = 10 ** Math.floor(Math.log10(raw));
    const nice = [1, 2, 2.5, 5, 10].find((n) => n * size >= raw) ?? 10;

    return nice * size * unit;
});
const top = computed(
    () =>
        Math.max(
            3,
            Math.ceil(
                (showsLimit.value
                    ? Math.max(most.value, props.limit ?? 0)
                    : most.value) / step.value,
            ),
        ) * step.value,
);
const ticks = computed(() =>
    Array.from(
        { length: Math.round(top.value / step.value) + 1 },
        (_, index) => index * step.value,
    ),
);

const x = (moment: number) => {
    const [from, to] = props.range;
    const inner = Math.max(0, width.value - pad.left - pad.right);

    return pad.left + (to === from ? 1 : (moment - from) / (to - from)) * inner;
};
const y = (value: number) =>
    pad.top + (1 - value / top.value) * (HEIGHT - pad.top - pad.bottom);

const spots = computed(() =>
    props.points.map((item) => ({
        ...item,
        x: x(time(item.day)),
        y: y(item.value),
    })),
);
const line = computed(() =>
    spots.value.map((spot, i) => `${i ? 'L' : 'M'}${spot.x},${spot.y}`).join(),
);
const area = computed(() =>
    spots.value.length > 1
        ? `${line.value}L${spots.value.at(-1)?.x},${y(0)}L${spots.value[0].x},${y(0)}Z`
        : '',
);
const shown = computed(() =>
    active.value === null ? null : (spots.value[active.value] ?? null),
);
const shortDay = (moment: number) =>
    new Date(moment).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
    });

const follow = (event: PointerEvent) => {
    const at = event.clientX - (box.value?.getBoundingClientRect().left ?? 0);
    active.value = spots.value.reduce(
        (best, spot, i) =>
            Math.abs(spot.x - at) < Math.abs(spots.value[best].x - at)
                ? i
                : best,
        0,
    );
};
const move = (by: number) => {
    const end = spots.value.length - 1;
    active.value = Math.min(end, Math.max(0, (active.value ?? end) + by));
};
</script>

<template>
    <figure class="min-w-0">
        <figcaption :id="titleId" class="text-sm">
            <span class="text-muted-foreground">{{ title }}</span>
            <span v-if="last" class="block text-xl font-semibold"
                >{{ formatStorage(last.value) }}
                <span class="text-sm font-normal text-muted-foreground">{{
                    limit
                        ? `of ${formatStorage(limit)}`
                        : limit === null
                          ? 'no limit'
                          : ''
                }}</span></span
            >
        </figcaption>
        <div ref="box" class="relative mt-2">
            <svg
                v-if="width"
                :width="width"
                :height="HEIGHT"
                role="img"
                tabindex="0"
                :aria-labelledby="titleId"
                class="block touch-pan-y rounded-md outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                @pointermove="follow"
                @pointerdown="follow"
                @pointerleave="active = null"
                @focus="move(0)"
                @blur="active = null"
                @keydown.left.prevent="move(-1)"
                @keydown.right.prevent="move(1)"
            >
                <g v-for="tick in ticks" :key="tick">
                    <line
                        :x1="pad.left"
                        :x2="width - pad.right"
                        :y1="y(tick)"
                        :y2="y(tick)"
                        class="stroke-border"
                    />
                    <text
                        :x="pad.left - 8"
                        :y="y(tick)"
                        dy="0.32em"
                        text-anchor="end"
                        class="fill-muted-foreground text-[11px] tabular-nums"
                    >
                        {{ tick ? formatStorage(tick) : '0' }}
                    </text>
                </g>
                <text
                    :x="pad.left"
                    :y="HEIGHT - 6"
                    class="fill-muted-foreground text-[11px]"
                >
                    {{ shortDay(range[0]) }}
                </text>
                <text
                    :x="width - pad.right"
                    :y="HEIGHT - 6"
                    text-anchor="end"
                    class="fill-muted-foreground text-[11px]"
                >
                    {{ shortDay(range[1]) }}
                </text>
                <g v-if="showsLimit && limit">
                    <line
                        :x1="pad.left"
                        :x2="width - pad.right"
                        :y1="y(limit)"
                        :y2="y(limit)"
                        stroke-width="1.5"
                        stroke-dasharray="6 4"
                        class="stroke-muted-foreground"
                    />
                    <text
                        :x="width - pad.right"
                        :y="y(limit) - 5"
                        text-anchor="end"
                        class="fill-muted-foreground text-[11px]"
                    >
                        Limit {{ formatStorage(limit) }}
                    </text>
                </g>
                <path :d="area" class="fill-primary/10" />
                <path
                    :d="line"
                    fill="none"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    class="stroke-primary"
                />
                <line
                    v-if="shown"
                    :x1="shown.x"
                    :x2="shown.x"
                    :y1="pad.top"
                    :y2="y(0)"
                    class="stroke-muted-foreground"
                />
                <circle
                    v-if="shown ?? spots.at(-1)"
                    :cx="(shown ?? spots.at(-1))?.x"
                    :cy="(shown ?? spots.at(-1))?.y"
                    r="5"
                    stroke-width="2"
                    class="fill-primary stroke-card"
                />
            </svg>
            <p
                v-if="shown"
                class="pointer-events-none absolute top-0 rounded-lg border bg-popover px-2.5 py-1.5 text-xs whitespace-nowrap text-popover-foreground shadow-md"
                :style="
                    shown.x > width / 2
                        ? { right: `${width - shown.x + 10}px` }
                        : { left: `${shown.x + 10}px` }
                "
                aria-live="polite"
            >
                <span class="block font-semibold">{{
                    formatStorage(shown.value)
                }}</span>
                <span class="text-muted-foreground">{{
                    formatDate(`${shown.day}T00:00:00`)
                }}</span>
            </p>
        </div>
    </figure>
</template>
