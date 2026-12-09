<script setup lang="ts">
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { useDocumentVisibility } from '@vueuse/core';
import { Plus } from '@lucide/vue';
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
import { generate, history } from '@/routes';
import { isGenerationActive, type GenerationResult } from '@/types/generation';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'History', href: history() }],
    },
});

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

    <section class="mx-auto w-full max-w-6xl px-4 py-6 sm:px-8 sm:py-10">
        <header class="mb-8 flex flex-wrap items-start justify-between gap-4">
            <div class="space-y-2">
                <h1 class="text-3xl font-semibold tracking-tight">
                    Generation history
                </h1>
                <p class="text-sm text-muted-foreground">
                    Track the status of your image generations.
                </p>
            </div>
            <Button as-child>
                <Link :href="generate()">
                    <Plus />
                    New generation
                </Link>
            </Button>
        </header>

        <div class="mb-5 flex items-center justify-between gap-4">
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

        <p
            v-if="visibleGenerations.length === 0"
            class="text-sm text-muted-foreground"
        >
            {{
                statusFilter === 'All statuses'
                    ? 'No generations yet.'
                    : 'No generations match this status.'
            }}
        </p>

        <ul v-else class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
            <li
                v-for="generation in visibleGenerations"
                :key="generation.id"
                class="flex min-w-0 flex-col"
            >
                <GenerationResultCard :generation="generation" class="flex-1" />
            </li>
        </ul>
    </section>
</template>
