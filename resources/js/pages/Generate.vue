<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import DashboardPage from '@/components/DashboardPage.vue';
import { Images, LoaderCircle } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import OnboardingGuide from '@/components/OnboardingGuide.vue';
import GenerationComposer from '@/components/GenerationComposer.vue';
import GenerationResultCard from '@/components/GenerationResultCard.vue';
import { Button } from '@/components/ui/button';
import {
    maxPromptLength,
    useGenerationSubmission,
} from '@/composables/useGenerationSubmission';
import { useCreditBalance } from '@/composables/useCreditBalance';
import { useGenerationStatus } from '@/composables/useGenerationStatus';
import {
    estimateGenerationCost,
    formatEstimate,
    type Pricing,
    type Quality,
    type Size,
} from '@/lib/generationPricing';
import { history } from '@/routes';
import {
    needsGenerationRefresh,
    type GenerationResult,
} from '@/types/generation';

const generationGuideSteps = [
    {
        target: 'settings',
        title: 'Choose your image settings',
        text: 'Image shape sets the frame. Quality controls the level of detail. Add an optional reference image to guide the result.',
    },
    {
        target: 'cost',
        title: 'Check the estimated cost',
        text: 'This shows the estimated credit cost before you generate. It updates as you change the settings, add references, or write your prompt.',
    },
    {
        target: 'prompt',
        title: 'Write your prompt',
        text: 'Describe what you want to see. Include the subject, setting, or style, then review the cost and select Generate image.',
    },
] as const;

const props = defineProps<{
    showGenerationGuide: boolean;
    pricing: Pricing | null;
    generations: GenerationResult[];
}>();
const currentGenerationId = ref<number | null>(null);
const { generations, statusError, track, refresh, cancelRefresh } =
    useGenerationStatus(() => props.generations, currentGenerationId);
const currentGeneration = computed(() =>
    generations.value.find(({ id }) => id === currentGenerationId.value),
);
const recentGenerations = computed(() =>
    generations.value
        .filter(({ id }) => id !== currentGenerationId.value)
        .slice(0, 3),
);

const prompt = ref('');
const size = ref<Size>('1024x1024');
const quality = ref<Quality>('medium');
const referenceUrls = ref<string[]>([]);

const {
    isGenerating,
    isRetryCoolingDown,
    canRetry,
    promptError,
    formError,
    updatedPricing,
    pendingEstimate,
    resetSubmission,
    submitGeneration,
} = useGenerationSubmission();

const trimmedPrompt = computed(() => prompt.value.trim());
const promptLength = computed(() => Array.from(trimmedPrompt.value).length);

const estimatedCost = computed(() => {
    const pricing = updatedPricing.value ?? props.pricing;

    return (
        pendingEstimate.value ??
        (pricing
            ? estimateGenerationCost(
                  pricing,
                  size.value,
                  quality.value,
                  promptLength.value,
                  referenceUrls.value.length,
              )
            : null)
    );
});

const creditBalance = useCreditBalance();
const insufficientCredit = computed(() => {
    if (canRetry.value || !creditBalance.value || !estimatedCost.value) {
        return false;
    }

    const [dollars, fraction = ''] = creditBalance.value.available.split('.');
    const availableMicrodollars =
        Number(dollars) * 1_000_000 +
        Number(fraction.padEnd(6, '0').slice(0, 6));

    return availableMicrodollars < estimatedCost.value.maximum;
});

watch([trimmedPrompt, size, quality, referenceUrls], resetSubmission);
watch(prompt, () => {
    promptError.value = '';
});

const submitDisabled = computed(
    () =>
        !trimmedPrompt.value ||
        promptLength.value > maxPromptLength ||
        isGenerating.value ||
        isRetryCoolingDown.value ||
        insufficientCredit.value,
);

const submitLabel = computed(() => {
    if (isGenerating.value) return 'Submitting…';
    if (isRetryCoolingDown.value) return 'Waiting to retry…';
    if (pendingEstimate.value) return 'Confirm estimate';

    return 'Generate image';
});

const composer = ref<InstanceType<typeof GenerationComposer> | null>(null);
function reusePrompt(generation: GenerationResult) {
    prompt.value = generation.prompt;
    composer.value?.focusPrompt();
}

async function submit() {
    if (submitDisabled.value) {
        return;
    }

    currentGenerationId.value = null;
    cancelRefresh();
    const generation = await submitGeneration({
        prompt: trimmedPrompt.value,
        size: size.value,
        quality: quality.value,
        reference_images: referenceUrls.value,
        estimate: estimatedCost.value,
    });
    if (generation) {
        track(generation);
        currentGenerationId.value = generation.id;
    }
    refresh();
}
</script>

<template>
    <Head title="Generate" />
    <DashboardPage title="Generate images" class="max-w-[68rem]">
        <OnboardingGuide
            v-if="showGenerationGuide"
            :steps="generationGuideSteps"
            finish-label="Write prompt"
            focus-target-on-finish
        />
        <GenerationComposer
            ref="composer"
            v-model:prompt="prompt"
            v-model:size="size"
            v-model:quality="quality"
            v-model:references="referenceUrls"
            :prompt-length="promptLength"
            :prompt-error="promptError"
            :form-error="formError"
            :estimate="estimatedCost ? formatEstimate(estimatedCost) : null"
            :estimate-changed="pendingEstimate !== null"
            :insufficient-credit="Boolean(trimmedPrompt) && insufficientCredit"
            :submitting="isGenerating"
            :disabled="submitDisabled"
            :submit-label="submitLabel"
            @submit="submit"
        />

        <Button
            v-if="generations.some(needsGenerationRefresh) || statusError"
            variant="outline"
            size="sm"
            @click="refresh"
        >
            Refresh status
        </Button>
        <p
            v-if="statusError"
            role="status"
            class="text-sm text-muted-foreground"
        >
            {{ statusError }}
        </p>

        <section
            v-if="currentGeneration || isGenerating"
            aria-labelledby="current-generation-title"
            class="min-w-0 space-y-3"
        >
            <h2 id="current-generation-title" class="text-base font-semibold">
                Current generation
            </h2>
            <GenerationResultCard
                v-if="currentGeneration"
                :key="currentGeneration.id"
                :generation="currentGeneration"
                class="mx-auto w-full max-w-xl"
                workspace
                @reuse="reusePrompt(currentGeneration)"
            />
            <div
                v-else
                role="status"
                class="studio-panel mx-auto flex w-full max-w-xl items-center justify-center gap-2 p-5 text-sm text-muted-foreground"
            >
                <LoaderCircle
                    class="size-4 motion-safe:animate-spin"
                    aria-hidden="true"
                />
                Submitting prompt…
            </div>
        </section>

        <section aria-labelledby="generations-title" class="min-w-0 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="generations-title" class="text-base font-semibold">
                    Recent generations
                </h2>
                <Button as-child variant="outline" size="sm">
                    <Link :href="history()">View history</Link>
                </Button>
            </div>
            <div
                v-if="!recentGenerations.length"
                class="studio-panel grid min-h-40 place-content-center justify-items-center gap-2 p-5 text-center"
            >
                <Images class="size-5 text-primary" aria-hidden="true" />
                <p class="text-sm font-medium">No recent generations</p>
                <p class="text-sm text-muted-foreground">
                    Earlier generations will appear here.
                </p>
            </div>
            <div
                v-else
                class="grid items-start gap-4 sm:grid-cols-2 xl:grid-cols-3"
            >
                <GenerationResultCard
                    v-for="generation in recentGenerations"
                    :key="generation.id"
                    :generation="generation"
                    workspace
                    :reuse-disabled="isGenerating"
                    @reuse="reusePrompt(generation)"
                />
            </div>
        </section>
    </DashboardPage>
</template>
