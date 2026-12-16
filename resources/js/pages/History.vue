<script setup lang="ts">
import { useOnboardingVisit } from '@/composables/useOnboardingVisit';
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import OnboardingGuide from '@/components/OnboardingGuide.vue';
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
import {
    needsGenerationRefresh,
    type GenerationResult,
} from '@/types/generation';

const props = defineProps<{
    recordOnboardingVisit: boolean;
    generations: GenerationResult[];
}>();

const statuses = [
    'Sending',
    'Review',
    'Queued',
    'Processing',
    'Succeeded',
    'Failed',
] as const;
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

const hasPendingUpdates = computed(() =>
    props.generations.some(needsGenerationRefresh),
);
const visibility = useDocumentVisibility();
const refreshFailed = ref(false);
let mounted = false;
let reloading = false;

function reportRefreshFailure() {
    refreshFailed.value = true;
    return false as const;
}

const reloadOptions = {
    only: ['generations', 'creditBalance'],
    onStart: () => {
        reloading = true;
    },
    onFinish: () => {
        reloading = false;
    },
    onSuccess: () => {
        refreshFailed.value = false;
    },
    onHttpException: reportRefreshFailure,
    onNetworkError: reportRefreshFailure,
};
const poll = usePoll(3000, reloadOptions, {
    autoStart: false,
    background: 'pause',
    mode: 'rest',
});

onMounted(() => {
    mounted = true;
    watch(
        hasPendingUpdates,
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
        if (tab !== 'visible' || !hasPendingUpdates.value || reloading) {
            return;
        }

        poll.stop();
        router.reload({
            ...reloadOptions,
            onFinish: () => {
                reloadOptions.onFinish();
                if (mounted && hasPendingUpdates.value) {
                    poll.start();
                }
            },
        });
    });
});

onBeforeUnmount(() => {
    mounted = false;
});
const showGuide = useOnboardingVisit(
    'history',
    () => props.recordOnboardingVisit,
);

// Keep the number of steps stable during the tour, even if polling updates the list.
const guideHasHistory = ref(false);
watch(
    showGuide,
    (show) => {
        if (show) guideHasHistory.value = props.generations.length > 0;
    },
    { flush: 'sync' },
);

const downloadableResult = computed(() =>
    visibleGenerations.value.find(
        ({ status, imageUrl }) => status === 'Succeeded' && imageUrl,
    ),
);

const historyGuideSteps = computed(() => {
    const emptyStep =
        statusFilter.value === 'All statuses'
            ? {
                  target: 'history-generate',
                  title: 'Make your first image',
                  text: 'Your generations will appear here. Select Generate an image when you’re ready to make one.',
              }
            : {
                  target: 'history-clear-filter',
                  title: 'See all generations',
                  text: 'No generations match this status. Select Clear filter to see all your generations again.',
              };
    if (!guideHasHistory.value) return [emptyStep];

    const result = visibleGenerations.value[0];
    return [
        {
            target: 'history-filter',
            title: 'Filter by status',
            text: 'Show successful images, generations still in the queue or processing, or attempts that failed.',
        },
        result
            ? {
                  target: 'history-result',
                  title: 'Read the result',
                  text: 'See when the image was requested, its status, the prompt used, and the actual cost when available.',
              }
            : emptyStep,
        ...(downloadableResult.value
            ? [
                  {
                      target: 'history-download',
                      title: 'Preview and download',
                      text: 'Select the image to open a larger preview, or select Download image to save it.',
                  },
              ]
            : []),
    ];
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
                    data-onboarding-target="history-filter"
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
            v-if="refreshFailed"
            class="text-sm text-muted-foreground"
            role="status"
        >
            Could not refresh generations. Retrying shortly.
        </p>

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
                <Link
                    :href="generate()"
                    data-onboarding-target="history-generate"
                    >Generate an image</Link
                >
            </Button>
            <Button
                v-else
                variant="outline"
                data-onboarding-target="history-clear-filter"
                @click="statusFilter = 'All statuses'"
                >Clear filter</Button
            >
        </div>

        <ul
            v-else
            class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,17rem),1fr))] gap-3"
        >
            <li
                v-for="(generation, index) in visibleGenerations"
                :data-onboarding-target="
                    index === 0 ? 'history-result' : undefined
                "
                :tabindex="index === 0 ? -1 : undefined"
                :key="generation.id"
                class="flex min-w-0 flex-col"
            >
                <GenerationResultCard
                    :generation="generation"
                    :highlight-download="
                        showGuide &&
                        guideHasHistory &&
                        generation.id === downloadableResult?.id
                    "
                    class="flex-1"
                />
            </li>
        </ul>
        <OnboardingGuide
            v-if="
                showGuide &&
                (guideHasHistory || visibleGenerations.length === 0)
            "
            :steps="historyGuideSteps"
            finish-label="Done"
            focus-target-on-finish
        />
    </DashboardPage>
</template>
