<script setup lang="ts">
import { computed, useId } from 'vue';
import { formatReportDate } from '@/lib/adminReport';
import { formatUsd } from '@/lib/formatUsd';

const props = defineProps<{
    title: string;
    values: { date: string; value: number | string }[];
    currency?: boolean;
}>();

const heading = useId();
const maximum = computed(() =>
    Math.max(0, ...props.values.map((point) => Number(point.value))),
);
const label = (value: number | string) =>
    props.currency ? formatUsd(value) : Number(value).toLocaleString('en-US');
</script>

<template>
    <section
        :aria-labelledby="heading"
        class="studio-panel min-w-0 overflow-hidden px-5 py-4"
    >
        <h2 :id="heading" class="font-semibold">{{ title }}</h2>
        <template v-if="maximum > 0">
            <div
                aria-hidden="true"
                class="mt-5 grid grid-cols-[auto_1fr] gap-x-2.5"
            >
                <div
                    class="flex h-32 flex-col justify-between text-right text-xs text-muted-foreground tabular-nums"
                >
                    <span>{{ label(maximum) }}</span>
                    <span>{{ label(0) }}</span>
                </div>
                <div
                    class="relative flex h-32 items-end gap-px border-y bg-[linear-gradient(to_bottom,transparent_calc(50%-0.5px),var(--border)_50%,transparent_calc(50%+0.5px))] sm:gap-0.5"
                >
                    <div
                        v-for="point in values"
                        :key="point.date"
                        class="flex h-full min-w-0 flex-1 items-end"
                        :title="`${formatReportDate(point.date)} · ${label(point.value)}`"
                    >
                        <div
                            class="w-full rounded-t-sm"
                            :class="currency ? 'bg-chart-2' : 'bg-primary/80'"
                            :style="{
                                height: `${(Number(point.value) / maximum) * 100}%`,
                            }"
                        />
                    </div>
                </div>
                <div
                    class="col-start-2 mt-2 flex justify-between gap-2 text-xs text-muted-foreground"
                >
                    <span>{{ formatReportDate(values[0]?.date ?? null) }}</span>
                    <span>{{
                        formatReportDate(values.at(-1)?.date ?? null)
                    }}</span>
                </div>
            </div>
            <details class="mt-3 text-sm">
                <summary class="w-fit cursor-pointer rounded-sm text-primary">
                    View daily data
                </summary>
                <dl
                    class="mt-3 max-h-48 space-y-1 overflow-auto text-muted-foreground"
                >
                    <div
                        v-for="point in values"
                        :key="point.date"
                        class="flex justify-between gap-2"
                    >
                        <dt>{{ formatReportDate(point.date) }}</dt>
                        <dd class="tabular-nums">{{ label(point.value) }}</dd>
                    </div>
                </dl>
            </details>
        </template>
        <p
            v-else
            class="grid min-h-40 place-content-center text-center text-sm text-muted-foreground"
        >
            No {{ currency ? 'recorded costs' : 'generations' }} in this period.
        </p>
    </section>
</template>
