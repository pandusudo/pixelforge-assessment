<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { LoaderCircle, Plus, Sparkles, X } from '@lucide/vue';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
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
        class="studio-panel min-w-0 space-y-3 p-3 sm:p-4"
        @submit.prevent="emit('submit')"
    >
        <label for="generation-prompt" class="block text-sm font-semibold"
            >Describe your image</label
        >
        <textarea
            ref="promptInput"
            id="generation-prompt"
            data-onboarding-target="prompt"
            v-model="prompt"
            rows="3"
            required
            placeholder="A city street after rain, with violet lights reflected in the pavement."
            :disabled="submitting"
            :aria-invalid="
                Boolean(promptError) || promptLength > maxPromptLength
            "
            aria-describedby="generation-prompt-feedback"
            class="block [field-sizing:content] max-h-52 min-h-20 w-full resize-none overflow-y-auto rounded-lg border border-input bg-background px-3 py-2.5 text-base outline-none focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/40 motion-safe:transition-[border-color,box-shadow] motion-safe:duration-150"
        />

        <div id="generation-prompt-feedback" class="empty:hidden">
            <p
                v-if="promptLength > maxPromptLength || promptError"
                class="px-2 text-sm text-destructive-foreground"
                role="alert"
            >
                {{
                    promptLength > maxPromptLength
                        ? 'Shorten your prompt to 2,000 characters.'
                        : promptError
                }}
            </p>
        </div>

        <div class="flex flex-wrap items-end gap-2 border-t pt-3 sm:gap-2.5">
            <div
                data-onboarding-target="settings"
                class="flex min-w-0 flex-[1_1_auto] flex-wrap items-end gap-2 sm:gap-2.5"
            >
                <div class="min-w-0 flex-1 basis-[5.5rem] sm:flex-none">
                    <label
                        for="generation-shape"
                        class="mb-1 block text-xs font-medium"
                        >Image shape</label
                    >
                    <Select v-model="size" :disabled="submitting">
                        <SelectTrigger
                            id="generation-shape"
                            type="button"
                            class="h-10 w-full sm:w-32"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="option in sizeOptions"
                                :key="option.value"
                                :value="option.value"
                                >{{ option.label }}</SelectItem
                            >
                        </SelectContent>
                    </Select>
                </div>
                <div class="min-w-0 flex-1 basis-[5.5rem] sm:flex-none">
                    <label
                        for="generation-quality"
                        class="mb-1 block text-xs font-medium"
                        >Quality</label
                    >
                    <Select v-model="quality" :disabled="submitting">
                        <SelectTrigger
                            id="generation-quality"
                            type="button"
                            class="h-10 w-full sm:w-28"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="(label, value) in qualityLabels"
                                :key="value"
                                :value="value"
                                >{{ label }}</SelectItem
                            >
                        </SelectContent>
                    </Select>
                </div>
                <Dialog :open="referenceOpen" @update:open="setReferenceOpen">
                    <DialogTrigger as-child>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="min-h-10 text-xs sm:text-sm"
                            aria-label="Add reference URL"
                            :disabled="
                                submitting || references.length >= maxReferences
                            "
                        >
                            <Plus />
                            <span class="hidden min-[360px]:inline"
                                >Reference</span
                            >
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Add reference image</DialogTitle>
                            <DialogDescription
                                >Paste an HTTP or HTTPS image URL. You can add
                                up to four references.</DialogDescription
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
                                class="text-sm text-destructive-foreground"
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
            </div>
            <div
                class="flex min-w-0 grow basis-full flex-wrap items-center justify-between gap-2.5 min-[900px]:ml-auto min-[900px]:grow-0 min-[900px]:basis-auto"
            >
                <output
                    data-onboarding-target="cost"
                    class="min-w-0 text-xs text-muted-foreground"
                >
                    Estimated cost
                    <span
                        class="block font-medium wrap-anywhere text-foreground tabular-nums"
                        >{{ estimate ?? 'Unavailable' }}</span
                    >
                </output>
                <Button type="submit" class="min-h-10" :disabled="disabled">
                    <LoaderCircle
                        v-if="submitting"
                        class="motion-safe:animate-spin"
                    />
                    <Sparkles v-else />
                    {{ submitLabel }}
                </Button>
            </div>
        </div>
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

        <div
            v-if="estimateChanged || insufficientCredit || formError"
            class="space-y-2"
        >
            <p v-if="estimateChanged" role="status" class="px-2 text-sm">
                Review the latest estimate before continuing.
            </p>
            <p
                v-if="insufficientCredit"
                role="status"
                class="px-2 text-sm text-destructive-foreground"
            >
                Your credit balance is too low. Choose lower-cost settings or
                <Link :href="usage()" class="underline">buy credits</Link>.
            </p>
            <p
                v-if="formError"
                role="alert"
                class="px-2 text-sm text-destructive-foreground"
            >
                {{ formError }}
            </p>
        </div>
    </form>
</template>
