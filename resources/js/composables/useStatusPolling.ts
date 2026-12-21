import { useDocumentVisibility } from '@vueuse/core';
import { onBeforeUnmount, onMounted, watch } from 'vue';

export function useStatusPolling(
    active: () => boolean,
    refresh: (finish: () => void, manual: boolean) => void,
) {
    const visibility = useDocumentVisibility();
    let startedAt = 0;
    let timer: ReturnType<typeof setTimeout> | undefined;
    let mounted = false;
    let pending = false;

    function schedule() {
        clearTimeout(timer);

        if (!active()) {
            startedAt = 0;
            return;
        }

        if (!mounted || pending || visibility.value !== 'visible') return;

        startedAt ||= Date.now();
        const elapsed = Date.now() - startedAt;
        const remaining = 900_000 - elapsed;
        if (remaining <= 0) return;

        const delay =
            elapsed < 120_000 ? 5_000 : elapsed < 300_000 ? 15_000 : 30_000;
        if (delay < remaining) timer = setTimeout(() => run(false), delay);
    }

    function run(manual = true) {
        clearTimeout(timer);
        if (!mounted || pending || visibility.value !== 'visible') return;

        if (manual) startedAt = Date.now();
        pending = true;
        refresh(() => {
            pending = false;
            schedule();
        }, manual);
    }

    onMounted(() => {
        mounted = true;
        schedule();
    });
    watch(active, schedule);
    watch(visibility, (state) => {
        if (
            state === 'visible' &&
            active() &&
            startedAt !== 0 &&
            Date.now() - startedAt < 900_000
        ) {
            run(false);
        } else {
            schedule();
        }
    });
    onBeforeUnmount(() => {
        mounted = false;
        clearTimeout(timer);
    });

    return { refresh: () => run() };
}
