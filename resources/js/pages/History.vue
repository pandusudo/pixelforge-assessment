<script setup lang="ts">
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import DashboardPage from '@/components/DashboardPage.vue';
import { useDocumentVisibility } from '@vueuse/core';
import { Images, Plus } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import GenerationResultCard from '@/components/GenerationResultCard.vue';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { generate } from '@/routes';
import { isGenerationActive, type GenerationResult } from '@/types/generation';

const props = defineProps<{ generations: GenerationResult[] }>();

const statuses = ['Queued', 'Processing', 'Succeeded', 'Failed'] as const;
const statusFilter = ref('All statuses');

const visibleGenerations = computed(() => {
    const selectedStatus = statusFilter.value;

    if (selectedStatus === 'All statuses') {
        return props.generations;
    }

    return props.generations.filter(
        (generation) => generation.status === selectedStatus,
    );
});

const hasActiveGenerations = computed(() =>
    props.generations.some(isGenerationActive),
);
const visibility = useDocumentVisibility();
let mounted = false;
let reloading = false;

const reloadOptions = {
    only: ['generations', 'creditBalance'],
    onStart: () => {
        reloading = true;
    },
    onFinish: () => {
        reloading = false;
    },
    onHttpException: () => false as const,
    onNetworkError: () => false as const,
};
const poll = usePoll(3000, reloadOptions, {
    autoStart: false,
    background: 'pause',
    mode: 'rest',
});

onMounted(() => {
    mounted = true;
    watch(
        hasActiveGenerations,
        (active) => {
            if (active) {
                poll.start();
            } else {
                poll.stop();
            }
        },
        { immediate: true },
    );

    watch(visibility, (tab) => {
        if (tab !== 'visible' || !hasActiveGenerations.value || reloading) {
            return;
        }

        poll.stop();
        router.reload({
            ...reloadOptions,
            onFinish: () => {
                reloadOptions.onFinish();
                if (mounted && hasActiveGenerations.value) {
                    poll.start();
                }
            },
        });
    });
});

onBeforeUnmount(() => {
    mounted = false;
});
</script>

<template>
    <Head title="History" />

    <DashboardPage title="Generation history">
        <template #actions>
            <Button as-child size="sm">
                <Link :href="generate()">
                    <Plus />
                    New generation
                </Link>
            </Button>
        </template>

        <div
            class="flex flex-wrap items-center justify-between gap-3 border-b pb-3"
        >
            <p class="text-sm text-muted-foreground" role="status">
                {{ visibleGenerations.length }}
                {{
                    visibleGenerations.length === 1
                        ? 'generation'
                        : 'generations'
                }}
            </p>
            <Select v-model="statusFilter">
                <SelectTrigger
                    aria-label="Filter by status"
                    class="w-40 bg-card"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent align="end">
                    <SelectItem value="All statuses">All statuses</SelectItem>
                    <SelectItem
                        v-for="status in statuses"
                        :key="status"
                        :value="status"
                    >
                        {{ status }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>

        <div
            v-if="visibleGenerations.length === 0"
            class="studio-panel grid justify-items-center gap-3 px-5 py-8 text-center"
        >
            <Images class="size-8 text-primary" aria-hidden="true" />
            <h2 class="text-lg font-semibold">
                {{
                    statusFilter === 'All statuses'
                        ? 'No generations yet'
                        : 'No matching generations'
                }}
            </h2>
            <Button
                v-if="statusFilter === 'All statuses'"
                as-child
                variant="outline"
            >
                <Link :href="generate()">Generate an image</Link>
            </Button>
            <Button
                v-else
                variant="outline"
                @click="statusFilter = 'All statuses'"
                >Clear filter</Button
            >
        </div>

        <ul
            v-else
            class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,17rem),1fr))] gap-3"
        >
            <li
                v-for="generation in visibleGenerations"
                :key="generation.id"
                class="flex min-w-0 flex-col"
            >
                <GenerationResultCard :generation="generation" class="flex-1" />
            </li>
        </ul>
    </DashboardPage>
</template>
