<script setup lang="ts">
import { CircleAlert, Clock3, ImageOff, LoaderCircle } from '@lucide/vue';
import { computed, ref } from 'vue';
import { isGenerationActive, type GenerationResult } from '@/types/generation';

const props = defineProps<{ generation: GenerationResult }>();
const failedImageUrl = ref<string | null>(null);

const statusStyles = {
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

const estimate = computed(() => {
    const range = props.generation.estimate;
    return range === null
        ? 'Unavailable'
        : `$${range.minimum}–$${range.maximum}`;
});

const actual = computed(() => {
    const cost = props.generation.actualCost;
    return cost === null
        ? isGenerationActive(props.generation)
            ? 'Pending'
            : 'Unavailable'
        : `$${cost}`;
});
</script>

<template>
    <div
        class="flex min-w-0 flex-col overflow-hidden rounded-xl border bg-card text-card-foreground"
    >
        <div
            class="grid aspect-[4/3] place-items-center bg-muted/60 text-center text-muted-foreground"
        >
            <img
                v-if="image"
                :key="image"
                :src="image"
                :alt="generation.prompt"
                class="size-full max-h-full min-h-0 object-contain"
                @error="failedImageUrl = image"
            />
            <div v-else class="space-y-2 p-4">
                <template v-if="generation.status === 'Queued'">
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
                    <CircleAlert class="mx-auto size-6" aria-hidden="true" />
                    <p class="text-sm">{{ generation.errorMessage }}</p>
                </template>
                <template v-else>
                    <ImageOff class="mx-auto size-6" aria-hidden="true" />
                    <p class="text-sm">Image unavailable or expired</p>
                </template>
            </div>
        </div>
        <div class="flex flex-1 flex-col gap-3 p-4">
            <div class="flex items-center justify-between gap-2">
                <span
                    class="rounded-full px-2.5 py-1 text-xs font-medium"
                    :class="statusStyles[generation.status]"
                    role="status"
                >
                    {{ generation.status }}
                </span>
                <time
                    :datetime="generation.date"
                    class="text-xs text-muted-foreground"
                    >{{ generation.date }}</time
                >
            </div>
            <p class="flex-1 text-sm leading-relaxed wrap-anywhere">
                {{ generation.prompt }}
            </p>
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
        </div>
    </div>
</template>
