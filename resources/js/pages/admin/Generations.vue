<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import DashboardPage from '@/components/DashboardPage.vue';
import Pagination from '@/components/admin/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    formatReportDate,
    generationIssues,
    reportPeriods,
} from '@/lib/adminReport';
import { formatUsd } from '@/lib/formatUsd';
import { generations as generationsRoute } from '@/routes/admin';
import { show as generationDetail } from '@/routes/admin/generation-details';
import { show as userDetail } from '@/routes/admin/users';
import type { AdminPage } from '@/types/admin';

type Filters = {
    q: string;
    period: number | null;
    status: string;
    quality: string;
    issue: string;
    user: number | null;
};

const props = defineProps<{
    filters: Filters;
    statuses: string[];
    qualities: string[];
    generations: AdminPage<{
        id: number;
        owner: { id: number; name: string };
        submittedAt: string;
        status: string;
        quality: string | null;
        providerCost: string | null;
        creditsUsed: string | null;
        delayed: boolean;
        missingCost: boolean;
    }>;
}>();

const filters = ref({
    ...props.filters,
    period: props.filters.period?.toString() ?? 'all',
    status: props.filters.status || 'all',
    quality: props.filters.quality || 'all',
    issue: props.filters.issue || 'all',
});

function applyFilters() {
    router.get(
        generationsRoute.url(),
        Object.fromEntries(
            Object.entries(filters.value).filter(
                ([key, value]) => value && (key === 'q' || value !== 'all'),
            ),
        ),
    );
}
</script>

<template>
    <Head title="Admin Generations" />
    <DashboardPage title="Generations">
        <form
            class="studio-panel grid grid-cols-2 gap-3 p-4 md:grid-cols-3 xl:grid-cols-6"
            @submit.prevent="applyFilters"
        >
            <label
                class="col-span-2 grid gap-1.5 text-sm font-medium md:col-span-1"
            >
                Generation ID
                <Input
                    v-model="filters.q"
                    type="search"
                    maxlength="64"
                    placeholder="ID, submission, or Pixelforge"
                />
            </label>
            <label class="grid gap-1.5 text-sm font-medium">
                Submitted (UTC)
                <Select v-model="filters.period">
                    <SelectTrigger class="w-full"
                        ><SelectValue
                    /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">All time</SelectItem>
                        <SelectItem
                            v-for="days in reportPeriods"
                            :key="days"
                            :value="String(days)"
                        >
                            Last {{ days }} days
                        </SelectItem>
                    </SelectContent>
                </Select>
            </label>
            <label class="grid gap-1.5 text-sm font-medium">
                Status
                <Select v-model="filters.status">
                    <SelectTrigger class="w-full"
                        ><SelectValue
                    /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">All statuses</SelectItem>
                        <SelectItem
                            v-for="status in statuses"
                            :key="status"
                            :value="status"
                        >
                            {{
                                status === 'review'
                                    ? 'Needs review'
                                    : status[0].toUpperCase() + status.slice(1)
                            }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </label>
            <label class="grid gap-1.5 text-sm font-medium">
                Quality
                <Select v-model="filters.quality">
                    <SelectTrigger class="w-full"
                        ><SelectValue
                    /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">All qualities</SelectItem>
                        <SelectItem
                            v-for="quality in qualities"
                            :key="quality"
                            :value="quality"
                        >
                            {{ quality[0].toUpperCase() + quality.slice(1) }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </label>
            <label class="grid gap-1.5 text-sm font-medium">
                Issue
                <Select v-model="filters.issue">
                    <SelectTrigger class="w-full"
                        ><SelectValue
                    /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">All issues</SelectItem>
                        <SelectItem
                            v-for="issue in generationIssues"
                            :key="issue.value"
                            :value="issue.value"
                        >
                            {{ issue.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </label>
            <label class="grid gap-1.5 text-sm font-medium">
                User ID
                <Input
                    :model-value="filters.user ?? undefined"
                    type="number"
                    min="1"
                    step="1"
                    placeholder="Any user"
                    @update:model-value="filters.user = Number($event) || null"
                />
            </label>
            <div class="col-span-full flex gap-2">
                <Button type="submit" size="sm">Apply filters</Button>
                <Button as-child variant="ghost" size="sm"
                    ><Link :href="generationsRoute()">Reset</Link></Button
                >
            </div>
        </form>

        <section
            aria-label="Generation results"
            class="studio-panel overflow-hidden"
        >
            <div v-if="generations.data.length" class="overflow-x-auto">
                <table class="w-full min-w-[48rem] text-sm">
                    <thead class="bg-muted/60 text-left">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-medium">
                                Generation
                            </th>
                            <th scope="col" class="px-4 py-3 font-medium">
                                User
                            </th>
                            <th scope="col" class="px-4 py-3 font-medium">
                                Submitted (UTC)
                            </th>
                            <th scope="col" class="px-4 py-3 font-medium">
                                Status
                            </th>
                            <th scope="col" class="px-4 py-3 font-medium">
                                Quality
                            </th>
                            <th
                                scope="col"
                                class="px-4 py-3 text-right font-medium"
                            >
                                Provider cost
                            </th>
                            <th
                                scope="col"
                                class="px-4 py-3 text-right font-medium"
                            >
                                Credits used
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="row in generations.data"
                            :key="row.id"
                            class="align-top"
                        >
                            <td class="px-4 py-3">
                                <Link
                                    :href="generationDetail(row.id)"
                                    class="rounded-sm font-medium text-primary tabular-nums hover:underline"
                                    >#{{ row.id }}</Link
                                >
                            </td>
                            <td class="px-4 py-3">
                                <Link
                                    :href="userDetail(row.owner.id)"
                                    class="rounded-sm font-medium text-primary hover:underline"
                                    >{{ row.owner.name }}</Link
                                >
                            </td>
                            <td
                                class="px-4 py-3 whitespace-nowrap text-muted-foreground"
                            >
                                {{ formatReportDate(row.submittedAt, true) }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1.5">
                                    <Badge
                                        :variant="
                                            row.status === 'succeeded'
                                                ? 'secondary'
                                                : 'outline'
                                        "
                                        class="capitalize"
                                        >{{
                                            row.status === 'review'
                                                ? 'Needs review'
                                                : row.status
                                        }}</Badge
                                    >
                                    <Badge v-if="row.delayed" variant="outline"
                                        >Delayed</Badge
                                    >
                                    <Badge
                                        v-if="row.missingCost"
                                        variant="outline"
                                        >Missing cost</Badge
                                    >
                                </div>
                            </td>
                            <td
                                class="px-4 py-3 text-muted-foreground capitalize"
                            >
                                {{ row.quality ?? '—' }}
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                {{
                                    row.providerCost === null
                                        ? 'Unavailable'
                                        : formatUsd(row.providerCost)
                                }}
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                {{
                                    row.creditsUsed === null
                                        ? 'Unavailable'
                                        : formatUsd(row.creditsUsed)
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p
                v-else
                class="px-4 py-10 text-center text-sm text-muted-foreground"
            >
                No generations match these filters.
            </p>
            <Pagination :page="generations" label="generations" />
        </section>
    </DashboardPage>
</template>
