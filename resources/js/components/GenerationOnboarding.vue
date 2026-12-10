<script setup lang="ts">
import { router, useHttp } from '@inertiajs/vue3';
import { useEventListener, useMediaQuery } from '@vueuse/core';
import {
    PopoverAnchor,
    PopoverArrow,
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
} from 'reka-ui';
import { computed, onMounted, onUnmounted, ref, useId, watch } from 'vue';
import { Button } from '@/components/ui/button';

type Step = 1 | 2 | 3;

const desktop = useMediaQuery('(min-width: 64rem)');
const step = ref<Step | null>(null);
const anchor = ref<HTMLElement>();
const heading = ref<HTMLElement>();
const titleId = useId();
const descriptionId = useId();
const saveError = ref('');
const progress = useHttp<{ step: 2 | 3 | null }, { step: Step | null }>({
    step: null,
});
let cancelRefresh: (() => void) | undefined;
let mounted = false;

const tip = computed(() => {
    switch (step.value) {
        case 1:
            return {
                target: 'prompt',
                title: 'Generate an image',
                text: 'Describe the image you want, choose its shape and quality, then click Generate image.',
            };
        case 2:
            return {
                target: 'balance',
                title: 'Check your credit balance',
                text: 'Your available credits appear here. Select the balance to open Usage and see your credit activity.',
            };
        case 3:
            return {
                target: desktop.value ? 'history' : 'menu',
                title: 'Find past generations',
                text: desktop.value
                    ? 'Open History to see your previous generation requests and results.'
                    : 'Open this menu and choose History to see your previous generation requests and results.',
            };
        default:
            return null;
    }
});

watch(
    tip,
    (current, _, onCleanup) => {
        const target = current
            ? document.querySelector<HTMLElement>(
                  `[data-onboarding-target="${current.target}"]`,
              )
            : null;
        anchor.value = target ?? undefined;
        if (target) {
            target.scrollIntoView({ block: 'nearest', inline: 'nearest' });
            target.classList.add('ring-2', 'ring-primary', 'ring-offset-2');
            onCleanup(() => {
                target.classList.remove(
                    'ring-2',
                    'ring-primary',
                    'ring-offset-2',
                );
            });
        }
    },
    { flush: 'post' },
);

function refreshStep() {
    cancelRefresh?.();
    router.reload({
        only: ['onboardingStep'],
        onCancelToken: (token) => {
            cancelRefresh = () => token.cancel();
        },
        onSuccess: (page) => {
            step.value = page.props.onboardingStep as Step | null;
        },
        onHttpException: () => false,
        onNetworkError: () => false,
        onFinish: () => {
            cancelRefresh = undefined;
        },
    });
}

onMounted(() => {
    mounted = true;
    refreshStep();
});
useEventListener('pageshow', (event) => {
    if (event.persisted) refreshStep();
});
onUnmounted(() => {
    mounted = false;
    cancelRefresh?.();
    progress.cancel();
});

function focusPrompt() {
    document
        .getElementById('generation-prompt')
        ?.focus({ preventScroll: true });
}

function pause() {
    step.value = null;
    focusPrompt();
}

async function save(next: 2 | 3 | null) {
    if (progress.processing) return;

    saveError.value = '';
    progress.step = next;
    try {
        const response = await progress.patch('/generate/onboarding');
        if (!mounted) return;
        if (!response) throw new Error('Missing onboarding progress');

        step.value = response.step;
        if (step.value === null) {
            focusPrompt();
        } else {
            heading.value?.focus({ preventScroll: true });
        }
    } catch {
        if (mounted)
            saveError.value = 'Could not save your progress. Try again.';
    }
}
</script>

<template>
    <PopoverRoot
        :open="Boolean(tip && anchor)"
        @update:open="
            (open) => {
                if (!open) pause();
            }
        "
    >
        <PopoverAnchor v-if="anchor" :reference="anchor" class="hidden" />
        <PopoverPortal>
            <PopoverContent
                v-if="tip"
                :side="tip.target === 'history' ? 'right' : 'bottom'"
                :align="tip.target === 'balance' ? 'end' : 'start'"
                :side-offset="10"
                :collision-padding="12"
                :aria-labelledby="titleId"
                :aria-describedby="descriptionId"
                class="z-50 grid w-80 max-w-[calc(100vw-24px)] gap-2 rounded-xl border bg-popover p-4 text-popover-foreground shadow-lg"
                @interact-outside.prevent
                @open-auto-focus.prevent="
                    heading?.focus({ preventScroll: true })
                "
            >
                <PopoverArrow class="fill-popover" />
                <p class="text-xs text-muted-foreground">{{ step }} of 3</p>
                <h2
                    :id="titleId"
                    ref="heading"
                    tabindex="-1"
                    class="font-semibold focus:outline-none"
                >
                    {{ tip.title }}
                </h2>
                <p :id="descriptionId" class="text-sm text-muted-foreground">
                    {{ tip.text }}
                </p>
                <p
                    v-if="saveError"
                    role="alert"
                    class="text-sm text-destructive-foreground"
                >
                    {{ saveError }}
                </p>
                <div class="mt-2 flex justify-between gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        :disabled="progress.processing"
                        @click="save(null)"
                        >Skip tutorial</Button
                    >
                    <Button
                        type="button"
                        size="sm"
                        :disabled="progress.processing"
                        @click="save(step === 1 ? 2 : step === 2 ? 3 : null)"
                        >{{ step === 3 ? 'Done' : 'Next' }}</Button
                    >
                </div>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
