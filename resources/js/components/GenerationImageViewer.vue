<script setup lang="ts">
import { Minus, Plus, X } from '@lucide/vue';
import { useElementSize } from '@vueuse/core';
import {
    DialogClose,
    DialogContent,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
    DialogTrigger,
} from 'reka-ui';
import { computed, ref } from 'vue';

const props = defineProps<{ src: string; alt: string }>();
const open = ref(false);
const source = ref('');
const viewport = ref<HTMLElement | null>(null);
const { width, height } = useElementSize(viewport);
const natural = ref({ width: 0, height: 0 });
const failed = ref(false);
const zoom = ref(1);
const offset = ref({ x: 0, y: 0 });
const dragging = ref(false);
let pointer:
    | { id: number; x: number; y: number; startX: number; startY: number }
    | undefined;
let dragged = false;

const fit = computed(() =>
    natural.value.width && width.value && height.value
        ? Math.min(
              1,
              width.value / natural.value.width,
              height.value / natural.value.height,
          )
        : 0,
);
const ready = computed(() => fit.value > 0 && !failed.value);

function clampPosition(position: { x: number; y: number }, scale: number) {
    const xLimit = Math.max(
        0,
        (natural.value.width * fit.value * scale - width.value) / 2,
    );
    const yLimit = Math.max(
        0,
        (natural.value.height * fit.value * scale - height.value) / 2,
    );
    return {
        x: Math.max(-xLimit, Math.min(xLimit, position.x)),
        y: Math.max(-yLimit, Math.min(yLimit, position.y)),
    };
}

const imageStyle = computed(() => {
    const { x, y } = clampPosition(offset.value, zoom.value);
    return {
        width: `${natural.value.width * fit.value}px`,
        height: `${natural.value.height * fit.value}px`,
        transform: `translate(-50%, -50%) translate(${x}px, ${y}px) scale(${zoom.value})`,
    };
});

function setOpen(value: boolean) {
    if (value) {
        source.value = props.src;
        natural.value = { width: 0, height: 0 };
        zoom.value = 1;
        offset.value = { x: 0, y: 0 };
        failed.value = false;
        pointer = undefined;
        dragging.value = false;
        dragged = false;
    }
    open.value = value;
}

function imageLoaded(event: Event) {
    const image = event.currentTarget as HTMLImageElement;
    natural.value = { width: image.naturalWidth, height: image.naturalHeight };
}

function changeZoom(direction: number, event?: MouseEvent) {
    if (!ready.value) return;

    const next = Math.min(
        4,
        Math.max(1, direction > 0 ? zoom.value * 1.25 : zoom.value / 1.25),
    );
    if (next === zoom.value) return;

    const bounds = viewport.value?.getBoundingClientRect();
    const anchor =
        event && bounds
            ? {
                  x: event.clientX - bounds.left - bounds.width / 2,
                  y: event.clientY - bounds.top - bounds.height / 2,
              }
            : { x: 0, y: 0 };
    const current = clampPosition(offset.value, zoom.value);
    const ratio = next / zoom.value;
    offset.value = clampPosition(
        {
            x: anchor.x - (anchor.x - current.x) * ratio,
            y: anchor.y - (anchor.y - current.y) * ratio,
        },
        next,
    );
    zoom.value = next;
}

function wheelZoom(event: WheelEvent) {
    if (event.deltaY !== 0) changeZoom(-Math.sign(event.deltaY), event);
}

function panStart(event: PointerEvent) {
    if (event.button !== 0 || !event.isPrimary) return;

    dragged = false;
    if (zoom.value <= 1) return;

    const current = clampPosition(offset.value, zoom.value);
    pointer = {
        id: event.pointerId,
        x: event.clientX,
        y: event.clientY,
        startX: current.x,
        startY: current.y,
    };
    (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
}

function panMove(event: PointerEvent) {
    if (pointer?.id !== event.pointerId) return;

    const dx = event.clientX - pointer.x;
    const dy = event.clientY - pointer.y;
    if (!dragged && Math.hypot(dx, dy) < 5) return;

    dragged = true;
    dragging.value = true;
    offset.value = clampPosition(
        { x: pointer.startX + dx, y: pointer.startY + dy },
        zoom.value,
    );
}

function panEnd(event: PointerEvent) {
    if (pointer?.id !== event.pointerId) return;
    pointer = undefined;
    dragging.value = false;
}

function clickZoom(event: MouseEvent) {
    if (
        !dragged &&
        (!(event instanceof PointerEvent) || event.pointerType !== 'touch')
    ) {
        changeZoom(1, event);
    }
}

function keyboard(event: KeyboardEvent) {
    if (event.key === '+' || event.key === '=' || event.key === '-') {
        event.preventDefault();
        changeZoom(event.key === '-' ? -1 : 1);
    }
    const directions: Record<string, [number, number]> = {
        ArrowLeft: [40, 0],
        ArrowRight: [-40, 0],
        ArrowUp: [0, 40],
        ArrowDown: [0, -40],
    };
    const direction = directions[event.key];
    if (direction && ready.value) {
        event.preventDefault();
        const current = clampPosition(offset.value, zoom.value);
        offset.value = clampPosition(
            { x: current.x + direction[0], y: current.y + direction[1] },
            zoom.value,
        );
    }
}
</script>

<template>
    <DialogRoot :open="open" @update:open="setOpen">
        <DialogTrigger as-child>
            <button
                type="button"
                aria-label="Preview image"
                class="absolute inset-0 size-full cursor-zoom-in focus-visible:z-10 focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-ring hover:[&>img]:brightness-75 motion-safe:[&>img]:transition-[filter] motion-safe:[&>img]:duration-150"
            >
                <slot />
            </button>
        </DialogTrigger>
        <DialogPortal>
            <DialogOverlay class="fixed inset-0 z-50 bg-black/95" />
            <DialogContent
                class="fixed inset-0 z-50 overflow-hidden text-white"
                :aria-describedby="undefined"
                @keydown="keyboard"
                @click.self="setOpen(false)"
            >
                <DialogTitle class="sr-only">Image preview</DialogTitle>
                <div
                    ref="viewport"
                    class="absolute inset-3 touch-none overflow-hidden overscroll-none sm:inset-5"
                    @wheel.prevent="wheelZoom"
                    @click.self="setOpen(false)"
                >
                    <img
                        v-if="!failed"
                        :src="source"
                        :alt="alt"
                        draggable="false"
                        class="absolute top-1/2 left-1/2 max-w-none select-none"
                        :class="
                            dragging
                                ? 'cursor-grabbing'
                                : zoom > 1
                                  ? 'cursor-grab'
                                  : 'cursor-zoom-in'
                        "
                        :style="imageStyle"
                        @load="imageLoaded"
                        @error="failed = true"
                        @dragstart.prevent
                        @pointerdown="panStart"
                        @pointermove="panMove"
                        @pointerup="panEnd"
                        @pointercancel="panEnd"
                        @lostpointercapture="panEnd"
                        @click="clickZoom"
                        @contextmenu.prevent="changeZoom(-1, $event)"
                    />
                    <p
                        v-else
                        role="alert"
                        class="pointer-events-none absolute inset-0 grid place-items-center"
                    >
                        Image unavailable or expired
                    </p>
                </div>
                <div
                    class="absolute top-4 right-4 flex gap-2 sm:top-6 sm:right-6"
                    @click.self="setOpen(false)"
                >
                    <button
                        type="button"
                        aria-label="Zoom in"
                        class="grid size-11 place-items-center rounded-full bg-black/80 hover:bg-zinc-800 focus-visible:ring-2 focus-visible:ring-white disabled:opacity-45"
                        :disabled="!ready || zoom >= 4"
                        @click="changeZoom(1)"
                    >
                        <Plus class="size-5" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        aria-label="Zoom out"
                        class="grid size-11 place-items-center rounded-full bg-black/80 hover:bg-zinc-800 focus-visible:ring-2 focus-visible:ring-white disabled:opacity-45"
                        :disabled="!ready || zoom <= 1"
                        @click="changeZoom(-1)"
                    >
                        <Minus class="size-5" aria-hidden="true" />
                    </button>
                    <DialogClose
                        aria-label="Close image preview"
                        class="grid size-11 place-items-center rounded-full bg-black/80 hover:bg-zinc-800 focus-visible:ring-2 focus-visible:ring-white"
                        ><X class="size-5" aria-hidden="true"
                    /></DialogClose>
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
