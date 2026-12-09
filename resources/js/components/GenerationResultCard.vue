<script setup lang="ts">
import { CircleAlert, Clock3, ImageOff, LoaderCircle } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { isGenerationActive, type GenerationResult } from '@/types/generation';

const props = defineProps<{
    generation: GenerationResult;
    workspace?: boolean;
    reuseDisabled?: boolean;
}>();
defineEmits<{ reuse: [] }>();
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
        <p v-if="workspace" class="border-b px-4 py-3 text-sm font-medium">
            <span class="line-clamp-2 wrap-anywhere">{{
                generation.prompt
            }}</span>
        </p>
        <div
            :class="workspace ? 'min-h-32' : 'aspect-[4/3]'"
            class="grid place-items-center bg-muted/60 text-center text-muted-foreground"
        >
            <img
                v-if="image"
                :key="image"
                :src="image"
                :alt="generation.prompt"
                class="w-full object-contain"
                :class="
                    workspace ? 'max-h-[60vh]' : 'h-full max-h-full min-h-0'
                "
                @error="failedImageUrl = image"
            />
            <div
                v-else
                :role="workspace ? 'status' : undefined"
                class="space-y-2 p-4"
            >
                <template v-if="generation.delayed">
                    <Clock3 class="mx-auto size-6" aria-hidden="true" />
                    <p class="text-sm">
                        This is taking longer than usual.<span v-if="workspace">
                            You can check History later.</span
                        >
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
                    <CircleAlert class="mx-auto size-6" aria-hidden="true" />
                    <p class="text-sm">{{ generation.errorMessage }}</p>
                </template>
                <template v-else>
                    <ImageOff class="mx-auto size-6" aria-hidden="true" />
                    <p class="text-sm">Image unavailable or expired</p>
                </template>
            </div>
        </div>
        <template v-if="workspace">
            <div v-if="!isGenerationActive(generation)" class="space-y-3 p-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm">
                        Actual cost (USD)
                        <strong class="tabular-nums">{{ actual }}</strong>
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="reuseDisabled"
                        @click="$emit('reuse')"
                        >Reuse prompt</Button
                    >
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
