<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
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
import { generate, history } from '@/routes';
import type { GenerationResult } from '@/types/generation';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Generate', href: generate() }],
    },
});

const props = defineProps<{
    pricing: Pricing | null;
    latestGeneration: GenerationResult | null;
}>();
const { result, waiting, statusError, track } = useGenerationStatus(
    props.latestGeneration,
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

watch(
    () => result.value?.status,
    (status) => {
        if (status === 'Succeeded' || status === 'Failed') {
            router.reload({ only: ['creditBalance'] });
        }
    },
);

watch([trimmedPrompt, size, quality, referenceUrls], resetSubmission);
watch(prompt, () => {
    promptError.value = '';
});

const waitingForRecentGeneration = computed(
    () => waiting.value && !result.value?.delayed,
);

const submitDisabled = computed(
    () =>
        !trimmedPrompt.value ||
        promptLength.value > maxPromptLength ||
        isGenerating.value ||
        isRetryCoolingDown.value ||
        insufficientCredit.value ||
        waitingForRecentGeneration.value,
);

const submitLabel = computed(() => {
    if (isGenerating.value) return 'Submitting…';
    if (isRetryCoolingDown.value) return 'Waiting to retry…';
    if (waitingForRecentGeneration.value) return 'Generating…';
    if (pendingEstimate.value) return 'Confirm estimate';

    return 'Generate image';
});

const composer = ref<InstanceType<typeof GenerationComposer> | null>(null);
const resultSection = ref<HTMLElement | null>(null);

function reusePrompt() {
    if (result.value) {
        prompt.value = result.value.prompt;
        composer.value?.focusPrompt();
    }
}

async function submit() {
    if (submitDisabled.value) {
        return;
    }

    const generation = await submitGeneration({
        prompt: trimmedPrompt.value,
        size: size.value,
        quality: quality.value,
        reference_images: referenceUrls.value,
        estimate: estimatedCost.value,
    });
    if (generation) {
        track(generation);
        await nextTick();
        resultSection.value?.scrollIntoView({ block: 'nearest' });
    }
}
</script>

<template>
    <Head title="Generate" />

    <section
        class="mx-auto flex w-full max-w-4xl grow flex-col gap-6 px-4 pt-5 pb-4 sm:px-8 sm:pt-8"
    >
        <header class="flex items-center justify-between gap-4">
            <h1 class="text-xl font-semibold tracking-tight">Generate image</h1>
            <Button as-child variant="outline" size="sm">
                <Link :href="history()">History</Link>
            </Button>
        </header>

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

        <section
            v-if="result"
            ref="resultSection"
            aria-labelledby="latest-image-title"
            class="scroll-mt-4 space-y-3"
        >
            <h2 id="latest-image-title" class="text-lg font-semibold">
                Latest image
            </h2>
            <GenerationResultCard
                latest
                :reuse-disabled="isGenerating"
                @reuse="reusePrompt"
                :key="result.id"
                :generation="result"
            />
            <p
                v-if="waitingForRecentGeneration"
                class="text-sm text-muted-foreground"
            >
                You can leave this page and return to your result later.
            </p>
            <p
                v-if="statusError"
                role="status"
                class="text-sm text-muted-foreground"
            >
                {{ statusError }}
            </p>
        </section>
    </section>
</template>
