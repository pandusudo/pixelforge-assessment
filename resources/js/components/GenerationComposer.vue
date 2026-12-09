<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    LoaderCircle,
    Plus,
    RectangleHorizontal,
    RectangleVertical,
    Square,
    Sparkles,
    X,
} from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { maxPromptLength } from '@/composables/useGenerationSubmission';
import {
    type Quality,
    qualityOptions as qualityLabels,
    type Size,
    sizeOptions,
} from '@/lib/generationPricing';
import { usage } from '@/routes';

const prompt = defineModel<string>('prompt', { required: true });
const size = defineModel<Size>('size', { required: true });
const quality = defineModel<Quality>('quality', { required: true });
const references = defineModel<string[]>('references', { required: true });
const props = defineProps<{
    promptLength: number;
    promptError: string;
    formError: string;
    estimate: string | null;
    estimateChanged: boolean;
    insufficientCredit: boolean;
    submitting: boolean;
    disabled: boolean;
    submitLabel: string;
}>();
const emit = defineEmits<{ submit: [] }>();

const orientationIcons = {
    '1024x1024': Square,
    '1536x1024': RectangleHorizontal,
    '1024x1536': RectangleVertical,
};
const promptInput = ref<HTMLTextAreaElement | null>(null);
defineExpose({ focusPrompt: () => promptInput.value?.focus() });

const maxReferences = 4;
const referenceOpen = ref(false);
const reference = ref('');
const referenceError = ref('');

function setReferenceOpen(open: boolean) {
    referenceOpen.value = open;
    reference.value = '';
    referenceError.value = '';
}

function addReference() {
    if (props.submitting || references.value.length >= maxReferences) {
        return;
    }

    const value = reference.value.trim();
    const url = URL.canParse(value) ? new URL(value) : null;
    if (!url || !/^https?:\/\//i.test(value) || !url.hostname) {
        referenceError.value = 'Enter a valid HTTP or HTTPS image URL.';
        return;
    }

    references.value = [...references.value, value];
    setReferenceOpen(false);
}
</script>

<template>
    <form
        class="space-y-5 rounded-2xl border bg-card p-5 shadow-sm sm:p-6"
        @submit.prevent="emit('submit')"
    >
        <label for="generation-prompt" class="block text-base font-semibold"
            >Describe your image</label
        >
        <textarea
            ref="promptInput"
            id="generation-prompt"
            v-model="prompt"
            rows="3"
            required
            placeholder="A ceramic coffee cup on a wooden table in morning light."
            :disabled="submitting"
            :aria-invalid="
                Boolean(promptError) || promptLength > maxPromptLength
            "
            aria-describedby="generation-prompt-feedback"
            class="block [field-sizing:content] max-h-44 min-h-[5.5rem] w-full resize-none overflow-y-auto rounded-lg border border-input bg-background px-3 py-3 text-base outline-none focus-visible:ring-2 focus-visible:ring-ring/40"
        />

        <div id="generation-prompt-feedback" class="empty:hidden">
            <p
                v-if="promptLength > maxPromptLength || promptError"
                class="px-2 text-sm text-destructive"
                role="alert"
            >
                {{
                    promptLength > maxPromptLength
                        ? 'Shorten your prompt to 2,000 characters.'
                        : promptError
                }}
            </p>
        </div>

        <div class="grid gap-4 sm:grid-cols-[1fr_9rem]">
            <fieldset :disabled="submitting">
                <legend class="mb-2 text-sm font-medium">Image shape</legend>
                <div class="grid grid-cols-3 gap-1.5">
                    <label
                        v-for="option in sizeOptions"
                        :key="option.value"
                        class="min-w-0"
                    >
                        <input
                            v-model="size"
                            type="radio"
                            name="image-shape"
                            :value="option.value"
                            class="peer sr-only"
                        />
                        <span
                            class="flex min-h-11 cursor-pointer flex-col items-center justify-center gap-1 rounded-md border px-1 py-2 text-xs peer-checked:border-primary peer-checked:bg-accent peer-checked:font-semibold peer-focus-visible:ring-2 peer-focus-visible:ring-ring sm:flex-row sm:gap-2 sm:text-sm"
                            :title="option.value"
                        >
                            <component
                                :is="orientationIcons[option.value]"
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {{ option.label }}
                        </span>
                    </label>
                </div>
            </fieldset>
            <div>
                <label
                    for="generation-quality"
                    class="mb-2 block text-sm font-medium"
                    >Quality</label
                >
                <select
                    id="generation-quality"
                    v-model="quality"
                    :disabled="submitting"
                    class="min-h-11 w-full rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option
                        v-for="(label, value) in qualityLabels"
                        :key="value"
                        :value="value"
                    >
                        {{ label }}
                    </option>
                </select>
            </div>
        </div>
        <Dialog :open="referenceOpen" @update:open="setReferenceOpen">
            <DialogTrigger as-child>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="submitting || references.length >= maxReferences"
                >
                    <Plus /> Add reference URL
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Add reference image</DialogTitle>
                    <DialogDescription
                        >Paste an HTTP or HTTPS image URL. You can add up to
                        four references.</DialogDescription
                    >
                </DialogHeader>
                <div class="space-y-3">
                    <label
                        for="generation-reference"
                        class="text-sm font-medium"
                        >Image URL</label
                    >
                    <Input
                        id="generation-reference"
                        v-model="reference"
                        @keydown.enter.prevent="addReference"
                        inputmode="url"
                        placeholder="https://example.com/image.png"
                    />
                    <p
                        v-if="referenceError"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ referenceError }}
                    </p>
                    <DialogFooter>
                        <Button type="button" @click="addReference"
                            >Add reference</Button
                        >
                    </DialogFooter>
                </div>
            </DialogContent>
        </Dialog>
        <ul
            v-if="references.length"
            aria-label="Reference images"
            class="flex flex-wrap gap-2"
        >
            <li
                v-for="(url, index) in references"
                :key="index"
                class="flex max-w-full min-w-0 items-center gap-1 rounded-full border bg-muted px-2 text-xs"
            >
                <span :title="url" class="max-w-44 truncate">{{ url }}</span>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    class="size-7 shrink-0 rounded-full"
                    :aria-label="`Remove reference ${index + 1}`"
                    :disabled="submitting"
                    @click="
                        references = references.filter(
                            (_, position) => position !== index,
                        )
                    "
                    ><X
                /></Button>
            </li>
        </ul>

        <div class="space-y-3 border-t pt-4">
            <p v-if="estimateChanged" role="status" class="px-2 text-sm">
                Review the latest estimate before continuing.
            </p>
            <p
                v-if="insufficientCredit"
                role="status"
                class="px-2 text-sm text-destructive"
            >
                Your credit balance is too low. Choose lower-cost settings or
                <Link :href="usage()" class="underline">buy credits</Link>.
            </p>
            <p
                v-if="formError"
                role="alert"
                class="px-2 text-sm text-destructive"
            >
                {{ formError }}
            </p>

            <div
                class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-end sm:gap-5"
            >
                <output class="text-sm text-muted-foreground">
                    Estimated cost
                    <span
                        class="block font-medium text-foreground tabular-nums"
                        >{{ estimate ?? 'Unavailable' }}</span
                    >
                </output>
                <Button type="submit" :disabled="disabled">
                    <LoaderCircle
                        v-if="submitting"
                        class="motion-safe:animate-spin"
                    />
                    <Sparkles v-else />
                    {{ submitLabel }}
                </Button>
            </div>
        </div>
    </form>
</template>
