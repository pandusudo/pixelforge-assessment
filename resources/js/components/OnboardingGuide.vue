<script setup lang="ts">
import { Sparkles } from '@lucide/vue';
import { useRafFn } from '@vueuse/core';
import {
    PopoverAnchor,
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
} from 'reka-ui';
import { computed, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    steps: readonly { target: string; title: string; text: string }[];
    finishLabel: string;
    focusTargetOnFinish?: boolean;
}>();

const index = ref(0);
const step = computed(() => props.steps[index.value]!);
const anchor = ref<HTMLElement>();
const heading = ref<HTMLElement>();
const open = ref(false);
const nextStep = ref<number | null>(null);
const description = useId();

const overlay = ref<HTMLElement>();
const outline = ref<HTMLElement>();
const connector = ref<HTMLElement>();

function edge(rect: DOMRect, dx: number, dy: number) {
    const scale =
        1 /
        Math.max(
            Math.abs(dx) / (rect.width / 2),
            Math.abs(dy) / (rect.height / 2),
        );
    return {
        x: rect.left + rect.width / 2 + dx * scale,
        y: rect.top + rect.height / 2 + dy * scale,
    };
}

const { pause, resume } = useRafFn(
    () => {
        const target = anchor.value;
        const card = heading.value?.closest<HTMLElement>('.tour-popover');
        if (
            !target ||
            !card ||
            !overlay.value ||
            !outline.value ||
            !connector.value
        )
            return;

        const box = target.getBoundingClientRect();
        const tip = card.getBoundingClientRect();
        const padding = 3;
        const bounds = new DOMRect(
            box.left - padding,
            box.top - padding,
            box.width + padding * 2,
            box.height + padding * 2,
        );
        overlay.value.style.visibility =
            box.width > 0 &&
            box.height > 0 &&
            box.bottom > 0 &&
            box.right > 0 &&
            box.top < window.innerHeight &&
            box.left < window.innerWidth
                ? 'visible'
                : 'hidden';
        Object.assign(outline.value.style, {
            left: `${bounds.left}px`,
            top: `${bounds.top}px`,
            width: `${bounds.width}px`,
            height: `${bounds.height}px`,
        });

        const dx = tip.left + tip.width / 2 - (bounds.left + bounds.width / 2);
        const dy = tip.top + tip.height / 2 - (bounds.top + bounds.height / 2);
        const overlaps =
            bounds.left <= tip.right &&
            bounds.right >= tip.left &&
            bounds.top <= tip.bottom &&
            bounds.bottom >= tip.top;
        if (overlaps || !tip.width || !tip.height) {
            connector.value.style.width = '0';
            return;
        }

        const from = edge(bounds, dx, dy);
        const to = edge(tip, -dx, -dy);
        Object.assign(connector.value.style, {
            left: `${from.x}px`,
            top: `${from.y}px`,
            width: `${Math.hypot(to.x - from.x, to.y - from.y)}px`,
            transform: `rotate(${Math.atan2(to.y - from.y, to.x - from.x)}rad)`,
        });
    },
    { immediate: false },
);

watch(
    heading,
    (element) => {
        if (element) resume();
        else pause();
    },
    { flush: 'post' },
);

function updateAnchor() {
    anchor.value =
        document.querySelector<HTMLElement>(
            `[data-onboarding-target="${step.value.target}"]`,
        ) ?? undefined;
}

watch(
    step,
    () => {
        if (open.value) updateAnchor();
    },
    { flush: 'post' },
);

watch(
    () => props.steps.length,
    (length) => {
        index.value = Math.min(index.value, length - 1);
    },
    { flush: 'sync' },
);

function showStep(next: number) {
    index.value = Math.min(next, props.steps.length - 1);
    updateAnchor();
    anchor.value?.scrollIntoView({ block: 'nearest' });
    open.value = Boolean(anchor.value);
}

function moveTo(next: number) {
    if (!open.value) return;
    nextStep.value = next;
    open.value = false;
}

function afterClose() {
    const next = nextStep.value;
    nextStep.value = null;
    if (next !== null) {
        showStep(next);
    } else if (
        props.focusTargetOnFinish &&
        index.value === props.steps.length - 1
    ) {
        anchor.value?.focus({ preventScroll: true });
    }
}

onMounted(() => showStep(0));
onBeforeUnmount(() => {
    nextStep.value = null;
});
</script>

<template>
    <PopoverRoot v-model:open="open">
        <PopoverAnchor v-if="anchor" :reference="anchor" class="hidden" />
        <PopoverPortal>
            <PopoverContent
                :key="index"
                :aria-label="step.title"
                :aria-describedby="description"
                :side-offset="20"
                :collision-padding="12"
                prioritize-position
                sticky="always"
                class="tour-popover relative z-50 w-80 max-w-[calc(100vw-24px)] rounded-xl border bg-popover text-popover-foreground shadow-lg"
                @open-auto-focus.prevent="
                    heading?.focus({ preventScroll: true })
                "
                @close-auto-focus.prevent="afterClose"
                @interact-outside.prevent
            >
                <div
                    class="grid max-h-[calc(100dvh-26px)] gap-2 overflow-y-auto rounded-xl p-4"
                >
                    <span
                        class="grid size-8 place-items-center rounded-full bg-primary/15 text-primary"
                    >
                        <Sparkles class="size-4" aria-hidden="true" />
                    </span>
                    <p class="text-xs text-muted-foreground">
                        {{ index + 1 }} of {{ steps.length }}
                    </p>
                    <h2
                        ref="heading"
                        tabindex="-1"
                        class="font-semibold outline-none"
                    >
                        {{ step.title }}
                    </h2>
                    <p :id="description" class="text-sm text-muted-foreground">
                        {{ step.text }}
                    </p>
                    <div class="flex flex-wrap justify-end gap-2">
                        <Button variant="ghost" size="sm" @click="open = false"
                            >Close</Button
                        >
                        <Button
                            v-if="index > 0"
                            variant="outline"
                            size="sm"
                            @click="moveTo(index - 1)"
                            >Back</Button
                        >
                        <Button
                            v-if="index < steps.length - 1"
                            size="sm"
                            @click="moveTo(index + 1)"
                            >Next</Button
                        >
                        <Button v-else size="sm" @click="open = false">{{
                            finishLabel
                        }}</Button>
                    </div>
                </div>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
    <Teleport to="body">
        <div
            v-if="heading"
            ref="overlay"
            aria-hidden="true"
            class="tour-overlay pointer-events-none invisible fixed inset-0 z-49 overflow-hidden"
            :class="{ 'tour-overlay-closing': !open }"
        >
            <div
                ref="outline"
                class="tour-outline absolute rounded-md border"
            />
            <div
                ref="connector"
                class="tour-connector absolute h-px origin-left"
            />
        </div>
    </Teleport>
</template>

<style>
.tour-outline {
    border-color: color-mix(in srgb, var(--primary) 65%, transparent);
}

.tour-connector {
    background-color: color-mix(in srgb, var(--primary) 65%, transparent);
}

@media (prefers-reduced-motion: no-preference) {
    .tour-overlay-closing {
        animation: tour-overlay-exit 150ms ease-in both;
    }
}

@keyframes tour-overlay-exit {
    to {
        opacity: 0;
    }
}

@media (prefers-reduced-motion: no-preference) {
    .tour-popover {
        transform-origin: var(--reka-popover-content-transform-origin);
    }

    .tour-popover[data-state='open'] {
        animation: tour-enter 220ms ease-out both;
    }

    .tour-popover[data-state='closed'] {
        animation: tour-exit 150ms ease-in both;
        pointer-events: none;
    }

    .tour-popover[data-state='open']::after {
        position: absolute;
        inset: -1px;
        border-radius: inherit;
        pointer-events: none;
        content: '';
        animation: tour-wave 2000ms 100ms ease-out infinite both;
    }
}

@keyframes tour-enter {
    from {
        opacity: 0;
        scale: 0.98;
    }
    to {
        opacity: 1;
        scale: 1;
    }
}

@keyframes tour-exit {
    from {
        opacity: 1;
        scale: 1;
    }
    to {
        opacity: 0;
        scale: 0.98;
    }
}

@keyframes tour-wave {
    0% {
        box-shadow: 0 0 0 1px
            color-mix(in srgb, var(--primary) 32%, transparent);
    }
    13% {
        box-shadow: 0 0 0 4px
            color-mix(in srgb, var(--primary) 22%, transparent);
    }
    38%,
    100% {
        box-shadow: 0 0 0 8px transparent;
    }
}
</style>
