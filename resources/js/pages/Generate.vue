<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { LoaderCircle, Plus, Sparkles, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import GenerationResultCard from '@/components/GenerationResultCard.vue';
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
    qualityOptions,
    type Size,
    sizeOptions,
} from '@/lib/generationPricing';
import { generate, history, usage } from '@/routes';
import type { GenerationResult } from '@/types/generation';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Generate', href: generate() }],
    },
});

const maxReferenceImages = 4;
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
const referenceImages = ref<{ id: number; url: string }[]>([]);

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

let nextReferenceId = 1;

const trimmedPrompt = computed(() => prompt.value.trim());
const promptLength = computed(() => Array.from(trimmedPrompt.value).length);

const referenceUrls = computed(() =>
    referenceImages.value.map(({ url }) => url.trim()).filter(Boolean),
);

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

async function submit() {
    if (waiting.value || insufficientCredit.value) {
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
    }
}

function addReferenceImage() {
    if (referenceImages.value.length < maxReferenceImages) {
        referenceImages.value.push({ id: nextReferenceId++, url: '' });
    }
}

function removeReferenceImage(index: number) {
    referenceImages.value.splice(index, 1);
}
</script>

<template>
    <Head title="Generate" />

    <section class="mx-auto w-full max-w-6xl px-4 py-6 sm:px-8 sm:py-10">
        <header class="mb-8 space-y-2">
            <h1 class="text-3xl font-semibold tracking-tight">
                Generate image
            </h1>
        </header>

        <div
            class="grid items-start gap-6 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]"
        >
            <form
                class="space-y-4 rounded-xl border bg-card p-5 text-card-foreground sm:p-6"
                @submit.prevent="submit"
            >
                <div class="space-y-2">
                    <label for="prompt" class="text-sm font-medium"
                        >Prompt</label
                    >
                    <textarea
                        id="prompt"
                        v-model="prompt"
                        :disabled="isGenerating"
                        :aria-invalid="
                            Boolean(promptError) ||
                            promptLength > maxPromptLength
                        "
                        aria-describedby="prompt-count prompt-error"
                        @input="promptError = ''"
                        rows="6"
                        required
                        placeholder="A small cabin in a misty pine forest, watercolor illustration"
                        class="w-full resize-y rounded-lg border border-input bg-background px-3 py-3 text-sm placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/30 focus-visible:outline-none"
                    />
                    <p id="prompt-count" class="text-xs text-muted-foreground">
                        {{ promptLength }} / {{ maxPromptLength }} characters
                    </p>
                    <p
                        id="prompt-error"
                        class="text-sm text-destructive"
                        aria-live="polite"
                    >
                        {{
                            promptLength > maxPromptLength
                                ? 'Shorten your prompt to 2,000 characters.'
                                : promptError
                        }}
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-2">
                        <label for="image-size" class="text-sm font-medium"
                            >Size</label
                        >
                        <Select v-model="size" :disabled="isGenerating">
                            <SelectTrigger id="image-size" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="option in sizeOptions"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="space-y-2">
                        <label for="image-quality" class="text-sm font-medium"
                            >Quality</label
                        >
                        <Select v-model="quality" :disabled="isGenerating">
                            <SelectTrigger id="image-quality" class="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="(label, value) in qualityOptions"
                                    :key="value"
                                    :value="value"
                                >
                                    {{ label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <fieldset class="space-y-3" :disabled="isGenerating">
                    <legend class="text-sm font-medium">
                        Reference images
                        <span class="font-normal text-muted-foreground"
                            >(optional)</span
                        >
                    </legend>
                    <p
                        id="reference-help"
                        class="text-xs text-muted-foreground"
                    >
                        Add up to {{ maxReferenceImages }} HTTP(S) image URLs as
                        style references.
                    </p>
                    <div
                        v-for="(reference, index) in referenceImages"
                        :key="reference.id"
                        class="flex items-center gap-2"
                    >
                        <Input
                            v-model.trim="reference.url"
                            type="url"
                            pattern="[Hh][Tt][Tt][Pp][Ss]?://.+"
                            title="Enter an image URL starting with http:// or https://"
                            placeholder="https://example.com/image.png"
                            :aria-label="`Reference image URL ${index + 1}`"
                            aria-describedby="reference-help"
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            :aria-label="`Remove reference image ${index + 1}`"
                            @click="removeReferenceImage(index)"
                        >
                            <X />
                        </Button>
                    </div>
                    <Button
                        v-if="referenceImages.length < maxReferenceImages"
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="addReferenceImage"
                    >
                        <Plus />
                        Add reference URL
                    </Button>
                </fieldset>

                <div class="space-y-1 rounded-lg border bg-muted/50 p-3">
                    <p class="text-sm font-medium">Estimated cost</p>
                    <p
                        v-if="creditBalance"
                        class="text-sm text-muted-foreground"
                    >
                        Available credit: ${{ creditBalance.available }}
                    </p>
                    <p
                        v-if="insufficientCredit"
                        role="status"
                        class="text-sm text-destructive"
                    >
                        Your credit balance is too low. Choose lower-cost
                        settings or
                        <Link :href="usage()" class="underline"
                            >Buy credits</Link
                        >.
                    </p>
                    <output
                        class="block text-lg font-semibold tabular-nums"
                        aria-live="polite"
                    >
                        <template v-if="!estimatedCost"
                            >Estimate unavailable</template
                        >
                        <template v-else-if="trimmedPrompt">{{
                            formatEstimate(estimatedCost)
                        }}</template>
                        <template v-else
                            >Enter a prompt to see the estimate</template
                        >
                    </output>
                    <p v-if="pendingEstimate" class="text-sm" role="status">
                        Review the latest estimate before continuing.
                    </p>
                    <p v-else class="text-xs text-muted-foreground">
                        Includes a 25% markup. Final cost depends on actual
                        token usage.
                    </p>
                </div>

                <p
                    v-if="formError"
                    class="text-sm text-destructive"
                    role="alert"
                >
                    {{ formError }}
                </p>

                <Button
                    type="submit"
                    :disabled="
                        !trimmedPrompt ||
                        promptLength > maxPromptLength ||
                        isGenerating ||
                        isRetryCoolingDown ||
                        insufficientCredit ||
                        waiting
                    "
                >
                    <LoaderCircle
                        v-if="isGenerating"
                        class="motion-safe:animate-spin"
                    />
                    <Sparkles v-else />
                    {{
                        isGenerating
                            ? 'Submitting…'
                            : isRetryCoolingDown
                              ? 'Waiting to retry…'
                              : waiting
                                ? 'Waiting for result…'
                                : pendingEstimate
                                  ? 'Confirm estimate'
                                  : 'Generate image'
                    }}
                </Button>
            </form>
            <section aria-labelledby="generation-result" class="space-y-3">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="generation-result" class="font-semibold">
                        Latest result
                    </h2>
                    <Button as-child variant="outline" size="sm">
                        <Link :href="history()">View history</Link>
                    </Button>
                </div>
                <GenerationResultCard
                    v-if="result"
                    :key="result.id"
                    :generation="result"
                />
                <p
                    v-else
                    class="rounded-xl border bg-card p-5 text-sm text-muted-foreground"
                >
                    Your result will appear here after you submit a prompt.
                </p>
                <p v-if="waiting" class="text-sm text-muted-foreground">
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
        </div>
    </section>
</template>
