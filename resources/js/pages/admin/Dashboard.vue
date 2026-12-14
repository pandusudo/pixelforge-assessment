<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowUpRight, Download } from '@lucide/vue';
import { computed } from 'vue';
import DashboardPage from '@/components/DashboardPage.vue';
import DailyChart from '@/components/admin/DailyChart.vue';
import { Button } from '@/components/ui/button';
import { generationIssues, reportPeriods } from '@/lib/adminReport';
import { formatUsd } from '@/lib/formatUsd';
import { dashboard, generations } from '@/routes/admin';
import { exportMethod as financeExport } from '@/routes/admin/finance';

const props = defineProps<{
    period: number;
    metrics: {
        totalUsers: number;
        newUsers: number;
        usersWithGenerations: number;
        generations: number;
        succeeded: number;
        failed: number;
        successRate: number | null;
        providerCost: string;
        creditsUsed: string;
        simulatedMargin: string;
        demoTopUps: string;
    };
    issues: Record<(typeof generationIssues)[number]['value'], number>;
    series: { date: string; generations: number; providerCost: string }[];
}>();

const count = (value: number) => value.toLocaleString('en-US');

const activity = computed(() => [
    {
        label: 'Total users',
        value: count(props.metrics.totalUsers),
        detail: 'All existing accounts',
    },
    { label: 'New users', value: count(props.metrics.newUsers) },
    {
        label: 'Users with submissions',
        value: count(props.metrics.usersWithGenerations),
    },
    { label: 'Generations', value: count(props.metrics.generations) },
    {
        label: 'Success rate',
        value:
            props.metrics.successRate === null
                ? '—'
                : `${props.metrics.successRate}%`,
        detail: `${count(props.metrics.succeeded)} succeeded · ${count(props.metrics.failed)} failed`,
    },
]);

const finance = computed(() => [
    { label: 'Recorded Pixelforge cost', value: props.metrics.providerCost },
    { label: 'Credits used', value: props.metrics.creditsUsed },
    { label: 'Simulated margin', value: props.metrics.simulatedMargin },
    { label: 'Demo top-ups', value: props.metrics.demoTopUps },
]);
</script>

<template>
    <Head title="Admin Overview" />
    <DashboardPage title="Overview" class="space-y-6">
        <template #actions>
            <div class="flex flex-wrap items-center gap-2">
                <nav
                    aria-label="Reporting period"
                    class="flex flex-wrap items-center gap-1 rounded-xl border bg-card p-1"
                >
                    <Link
                        v-for="days in reportPeriods"
                        :key="days"
                        :href="dashboard({ query: { period: days } })"
                        :aria-current="period === days ? 'true' : undefined"
                        class="rounded-lg px-3 py-1.5 text-sm font-medium text-muted-foreground hover:bg-muted aria-[current=true]:bg-accent aria-[current=true]:text-accent-foreground"
                        preserve-scroll
                    >
                        {{ days }} days
                    </Link>
                </nav>
                <Button as-child variant="outline" size="sm">
                    <a
                        :href="financeExport.url({ query: { period } })"
                        download
                    >
                        <Download aria-hidden="true" /> Download CSV
                    </a>
                </Button>
            </div>
        </template>

        <section aria-labelledby="overview-activity" class="space-y-3">
            <header
                class="flex flex-wrap items-baseline justify-between gap-x-3"
            >
                <h2 id="overview-activity" class="font-semibold">Activity</h2>
                <p class="text-sm text-muted-foreground">
                    Daily reporting in UTC
                </p>
            </header>
            <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
                <div
                    v-for="item in activity"
                    :key="item.label"
                    class="studio-panel p-4"
                >
                    <dt class="text-sm text-muted-foreground">
                        {{ item.label }}
                    </dt>
                    <dd
                        class="mt-2 text-2xl font-semibold tracking-tight tabular-nums"
                    >
                        {{ item.value }}
                    </dd>
                    <dd
                        v-if="item.detail"
                        class="mt-1 text-xs text-muted-foreground"
                    >
                        {{ item.detail }}
                    </dd>
                </div>
            </dl>
        </section>

        <section aria-labelledby="overview-finance" class="space-y-3">
            <h2 id="overview-finance" class="font-semibold">Costs & credits</h2>
            <dl
                class="studio-panel grid grid-cols-2 gap-px overflow-hidden bg-border sm:grid-cols-4"
            >
                <div
                    v-for="item in finance"
                    :key="item.label"
                    class="bg-card p-4"
                >
                    <dt class="text-sm text-muted-foreground">
                        {{ item.label }}
                    </dt>
                    <dd
                        class="mt-2 text-2xl font-semibold tracking-tight tabular-nums"
                    >
                        {{ formatUsd(item.value) }}
                    </dd>
                </div>
            </dl>
            <p class="text-sm text-muted-foreground">
                Simulated margin is credits used minus recorded Pixelforge cost.
            </p>
        </section>

        <div class="grid gap-3 lg:grid-cols-2">
            <DailyChart
                title="Generations by day"
                :values="
                    series.map((day) => ({
                        date: day.date,
                        value: day.generations,
                    }))
                "
            />
            <DailyChart
                title="Recorded Pixelforge cost by day"
                :values="
                    series.map((day) => ({
                        date: day.date,
                        value: day.providerCost,
                    }))
                "
                currency
            />
        </div>

        <section aria-labelledby="overview-operations" class="space-y-3">
            <h2 id="overview-operations" class="font-semibold">
                Generation issues
            </h2>
            <div class="grid gap-3 sm:grid-cols-3">
                <Link
                    v-for="issue in generationIssues"
                    :key="issue.value"
                    :href="
                        generations({ query: { period, issue: issue.value } })
                    "
                    class="studio-panel flex items-start justify-between gap-3 p-4 hover:border-primary/50 hover:bg-accent/35"
                >
                    <span class="grid gap-2">
                        <span class="text-sm text-muted-foreground">{{
                            issue.label
                        }}</span>
                        <span
                            class="text-2xl font-semibold tracking-tight tabular-nums"
                            >{{ count(issues[issue.value]) }}</span
                        >
                    </span>
                    <ArrowUpRight
                        class="size-4 text-primary"
                        aria-hidden="true"
                    />
                </Link>
            </div>
        </section>
    </DashboardPage>
</template>
