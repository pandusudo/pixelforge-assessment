<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Image, LoaderCircle, Plus, Sparkles, X } from '@lucide/vue';
import { computed, ref } from 'vue';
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
    useGenerationPreview,
} from '@/composables/useGenerationPreview';
import {
    estimateGenerationCost,
    qualityPricing,
    sizeOptions,
} from '@/lib/generationPricing';
import { generate } from '@/routes';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Generate', href: generate() }],
    },
});

const maxReferenceImages = 4;

const prompt = ref('');
const size = ref<(typeof sizeOptions)[number]['value']>('1024x1024');
const quality = ref<keyof typeof qualityPricing>('medium');
const referenceImages = ref<{ id: number; url: string }[]>([]);

const { preview, isGenerating, promptError, generatePreview } =
    useGenerationPreview();

let nextReferenceId = 1;

const trimmedPrompt = computed(() => prompt.value.trim());
const promptLength = computed(() => Array.from(trimmedPrompt.value).length);

const referenceUrls = computed(() =>
    referenceImages.value.map(({ url }) => url.trim()).filter(Boolean),
);

const estimatedCost = computed(() =>
    estimateGenerationCost(
        size.value,
        quality.value,
        promptLength.value,
        referenceUrls.value.length,
    ),
);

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
            <p class="text-sm text-muted-foreground">
                Describe an image to see how the generation flow works.
            </p>
        </header>

        <div class="grid items-start gap-6 lg:grid-cols-2">
            <form
                class="space-y-4 rounded-xl border bg-card p-5 text-card-foreground sm:p-6"
                @submit.prevent="generatePreview(trimmedPrompt, referenceUrls.length)"
            >
                <div class="space-y-2">
                    <label for="prompt" class="text-sm font-medium"
                        >Prompt</label
                    >
                    <textarea
                        id="prompt"
                        v-model="prompt"
                        :disabled="isGenerating"
                        :aria-invalid="Boolean(promptError) || promptLength > maxPromptLength"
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
                    <p id="prompt-error" class="text-sm text-destructive" aria-live="polite">
                        {{ promptLength > maxPromptLength ? 'Shorten your prompt to 2,000 characters.' : promptError }}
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
                                    v-for="(option, value) in qualityPricing"
                                    :key="value"
                                    :value="value"
                                >
                                    {{ option.label }}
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
                    <output class="block text-lg font-semibold tabular-nums">
                        {{
                            trimmedPrompt
                                ? estimatedCost
                                : 'Enter a prompt to see the estimate'
                        }}
                    </output>
                    <p class="text-xs text-muted-foreground">
                        Includes a 25% markup on demo rates. Final cost depends
                        on actual token usage.
                    </p>
                </div>

                <Button
                    type="submit"
                    :disabled="!trimmedPrompt || promptLength > maxPromptLength || isGenerating"
                >
                    <LoaderCircle
                        v-if="isGenerating"
                        class="motion-safe:animate-spin"
                    />
                    <Sparkles v-else />
                    {{ isGenerating ? 'Checking prompt…' : 'Generate image' }}
                </Button>
                <p class="text-xs text-muted-foreground">
                    Demo mode · No image is generated and no cost is recorded.
                </p>
            </form>

            <section
                aria-labelledby="result-heading"
                class="space-y-4 rounded-xl border bg-card p-5 text-card-foreground sm:p-6"
            >
                <h2 id="result-heading" class="text-sm font-medium">Result</h2>
                <div
                    role="status"
                    class="grid aspect-[4/3] place-items-center rounded-lg border border-dashed bg-muted/50 p-5 text-center"
                    :class="{
                        'border-primary/30 bg-accent': preview && !isGenerating,
                    }"
                >
                    <div class="space-y-2">
                        <LoaderCircle
                            v-if="isGenerating"
                            class="mx-auto size-7 text-primary motion-safe:animate-spin"
                        />
                        <Image v-else class="mx-auto size-7 text-primary" />
                        <p v-if="isGenerating" class="text-sm font-medium">
                            Generating preview…
                        </p>
                        <p v-else-if="preview" class="text-sm font-medium">
                            Mock preview ready
                        </p>
                        <p v-else class="text-sm font-medium">
                            Your image will appear here
                        </p>
                    </div>
                </div>
                <p
                    v-if="preview && !isGenerating"
                    class="text-sm wrap-anywhere text-muted-foreground"
                >
                    <span class="font-medium text-card-foreground"
                        >Prompt:</span
                    >
                    {{ preview.prompt }}
                </p>
                <p
                    v-if="preview?.referenceCount && !isGenerating"
                    class="text-sm text-muted-foreground"
                >
                    Reference images included: {{ preview.referenceCount }}
                </p>
            </section>
        </div>
    </section>
</template>
