<script setup lang="ts">
import { CircleX, Clock3, ImageOff, LoaderCircle, Upload } from '@lucide/vue';
import { computed, ref } from 'vue';
import GenerationDownloadButton from '@/components/GenerationDownloadButton.vue';
import GenerationImageViewer from '@/components/GenerationImageViewer.vue';
import { Button } from '@/components/ui/button';
import { formatUsd, formatUsdRange } from '@/lib/formatUsd';
import { isGenerationActive, type GenerationResult } from '@/types/generation';

const props = defineProps<{
    generation: GenerationResult;
    workspace?: boolean;
    highlightDownload?: boolean;
    reuseDisabled?: boolean;
}>();
defineEmits<{ reuse: [] }>();
const failedImageUrl = ref<string | null>(null);
const hasLongPrompt = computed(() => props.generation.prompt.length > 100);

const statusLabels = {
    Sending: 'Sending to Pixelforge',
    Review: 'Needs review',
};
const statusStyles = {
    Sending: 'bg-muted text-muted-foreground',
    Review: 'bg-accent text-accent-foreground',
    Queued: 'bg-muted text-muted-foreground',
    Processing: 'bg-accent text-accent-foreground',
    Succeeded: 'bg-primary/10 text-primary',
    Failed: 'bg-destructive/10 text-destructive-foreground',
};

const image = computed(() => {
    const { status, imageUrl } = props.generation;
    return status === 'Succeeded' && imageUrl !== failedImageUrl.value
        ? imageUrl
        : null;
});

const canDownload = computed(
    () =>
        props.generation.status === 'Succeeded' &&
        Boolean(props.generation.imageUrl),
);

const estimate = computed(() => {
    const range = props.generation.estimate;
    return range === null
        ? 'Unavailable'
        : formatUsdRange(range.minimum, range.maximum);
});

const actual = computed(() => {
    const { actualCost } = props.generation;
    return actualCost === null
        ? isGenerationActive(props.generation) ||
          props.generation.status === 'Succeeded'
            ? 'Pending'
            : 'Unavailable'
        : formatUsd(actualCost);
});

function markImageUnavailable(event: Event) {
    const failedUrl = (event.currentTarget as HTMLImageElement).getAttribute(
        'src',
    );

    if (failedUrl === props.generation.imageUrl) {
        failedImageUrl.value = failedUrl;
    }
}
</script>

<template>
    <div class="studio-panel flex min-w-0 flex-col overflow-hidden">
        <p v-if="workspace" class="border-b px-4 py-3 text-sm font-medium">
            <span class="line-clamp-2 wrap-anywhere">{{
                generation.prompt
            }}</span>
        </p>
        <div
            class="relative isolate overflow-hidden text-center text-muted-foreground"
            :class="[
                workspace ? 'aspect-[4/3]' : 'aspect-[4/3] sm:aspect-[16/10]',
                image
                    ? 'bg-muted/70'
                    : generation.status === 'Sending'
                      ? 'bg-primary/5 text-primary'
                      : generation.status === 'Failed'
                        ? 'border border-destructive/30 bg-destructive/5 text-destructive'
                        : generation.status === 'Succeeded'
                          ? 'border border-dashed border-amber-500/50 bg-amber-500/10 text-amber-700 dark:text-amber-300'
                          : 'bg-muted/70',
            ]"
        >
            <GenerationImageViewer
                v-if="image"
                :src="image"
                :alt="generation.prompt"
            >
                <img
                    :key="image"
                    loading="lazy"
                    :src="image"
                    :alt="generation.prompt"
                    class="size-full object-contain"
                    @error="markImageUnavailable"
                />
            </GenerationImageViewer>
            <div
                v-else
                :role="workspace ? 'status' : undefined"
                class="absolute inset-0 grid overflow-auto p-4"
                :class="{
                    'border-2 border-dashed border-primary/30':
                        generation.status === 'Sending',
                    'border-2 border-dashed border-amber-500/50':
                        generation.status === 'Succeeded',
                }"
            >
                <div class="m-auto max-w-full min-w-0 space-y-2 wrap-anywhere">
                    <template v-if="generation.delayed">
                        <Clock3 class="mx-auto size-6" aria-hidden="true" />
                        <p class="text-sm">
                            This is taking longer than usual.<span
                                v-if="workspace"
                            >
                                You can check History later.</span
                            >
                        </p>
                    </template>
                    <template v-else-if="generation.status === 'Sending'">
                        <Upload class="mx-auto size-6" aria-hidden="true" />
                        <p class="text-sm">
                            {{ statusLabels[generation.status] }}
                        </p>
                        <LoaderCircle
                            class="mx-auto size-4 motion-safe:animate-spin"
                            aria-hidden="true"
                        />
                    </template>
                    <template v-else-if="generation.status === 'Review'">
                        <p class="text-sm">
                            {{ statusLabels[generation.status] }}
                        </p>
                        <p
                            v-if="generation.status === 'Review'"
                            class="text-xs"
                        >
                            Submission is unconfirmed. Credits remain reserved.
                        </p>
                    </template>
                    <template v-else-if="generation.status === 'Queued'">
                        <Clock3 class="mx-auto size-6" aria-hidden="true" />
                        <p class="text-sm">Waiting in queue</p>
                    </template>
                    <template v-else-if="generation.status === 'Processing'">
                        <LoaderCircle
                            class="mx-auto size-6 motion-safe:animate-spin"
                            aria-hidden="true"
                        />
                        <p class="text-sm">Generating image</p>
                    </template>
                    <template v-else-if="generation.status === 'Failed'">
                        <span
                            class="mx-auto grid size-10 place-items-center rounded-full bg-destructive/10 text-destructive"
                        >
                            <CircleX class="size-6" aria-hidden="true" />
                        </span>
                        <p class="font-medium text-foreground">
                            Generation failed
                        </p>
                        <p
                            v-if="generation.errorMessage"
                            class="text-sm text-muted-foreground"
                        >
                            {{ generation.errorMessage }}
                        </p>
                    </template>
                    <template v-else-if="generation.imagePending">
                        <LoaderCircle
                            class="mx-auto size-6 motion-safe:animate-spin"
                            aria-hidden="true"
                        />
                        <p class="text-sm">Preparing preview</p>
                    </template>
                    <template v-else>
                        <ImageOff class="mx-auto size-6" aria-hidden="true" />
                        <p class="text-sm">Image unavailable or expired</p>
                        <p v-if="canDownload" class="text-xs">
                            Try downloading the image.
                        </p>
                    </template>
                </div>
            </div>
        </div>
        <template v-if="workspace">
            <div v-if="!isGenerationActive(generation)" class="space-y-3 p-4">
                <div class="flex flex-wrap items-start gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="reuseDisabled"
                        @click="$emit('reuse')"
                        >Reuse prompt</Button
                    >
                    <GenerationDownloadButton
                        v-if="canDownload"
                        :generation-id="generation.id"
                    />
                </div>
                <details class="border-t pt-3 text-sm">
                    <summary class="cursor-pointer font-medium">
                        Details
                    </summary>
                    <dl class="mt-3 grid gap-2 text-muted-foreground">
                        <div>
                            <dt>Prompt</dt>
                            <dd
                                class="wrap-anywhere whitespace-pre-wrap text-foreground"
                            >
                                {{ generation.prompt }}
                            </dd>
                        </div>
                        <div>
                            <dt>Created</dt>
                            <dd>
                                <time :datetime="generation.date">{{
                                    generation.date
                                }}</time>
                            </dd>
                        </div>
                        <div>
                            <dt>Estimated cost (USD)</dt>
                            <dd>{{ estimate }}</dd>
                        </div>
                        <div>
                            <dt>Actual cost (USD)</dt>
                            <dd class="tabular-nums">{{ actual }}</dd>
                        </div>
                    </dl>
                </details>
            </div>
        </template>
        <div v-else class="flex flex-1 flex-col gap-3 p-4">
            <div class="flex items-center justify-between gap-2">
                <span
                    class="rounded-full px-2.5 py-1 text-xs font-medium"
                    :class="statusStyles[generation.status]"
                    role="status"
                >
                    {{
                        generation.status === 'Sending' ||
                        generation.status === 'Review'
                            ? statusLabels[generation.status]
                            : generation.status
                    }}
                </span>
                <time
                    :datetime="generation.date"
                    class="text-xs text-muted-foreground"
                    >{{ generation.date }}</time
                >
            </div>
            <div class="flex-1">
                <p
                    class="text-sm leading-relaxed wrap-anywhere"
                    :class="{ 'line-clamp-3': hasLongPrompt }"
                >
                    {{ generation.prompt }}
                </p>
                <details v-if="hasLongPrompt" class="mt-1 text-sm">
                    <summary
                        class="cursor-pointer text-muted-foreground hover:text-foreground"
                    >
                        Full prompt
                    </summary>
                    <p class="mt-2 wrap-anywhere whitespace-pre-wrap">
                        {{ generation.prompt }}
                    </p>
                </details>
            </div>
            <dl class="grid grid-cols-2 gap-2 text-xs">
                <div>
                    <dt class="text-muted-foreground">Estimate (USD)</dt>
                    <dd class="font-medium wrap-anywhere tabular-nums">
                        {{ estimate }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Actual cost (USD)</dt>
                    <dd class="font-medium wrap-anywhere tabular-nums">
                        {{ actual }}
                    </dd>
                </div>
            </dl>
            <GenerationDownloadButton
                v-if="canDownload"
                :generation-id="generation.id"
                :onboarding-target="
                    highlightDownload ? 'history-download' : undefined
                "
            />
        </div>
    </div>
</template>
