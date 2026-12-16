import { router } from '@inertiajs/vue3';
import { useDocumentVisibility } from '@vueuse/core';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
    type Ref,
} from 'vue';
import {
    needsGenerationRefresh,
    type GenerationResult,
} from '@/types/generation';

export function useGenerationStatus(
    serverGenerations: () => GenerationResult[],
    currentGenerationId: Readonly<Ref<number | null>>,
) {
    const accepted = ref<GenerationResult[]>([]);
    const statusError = ref('');
    const visibility = useDocumentVisibility();
    const generations = computed(() => {
        const byId = new Map(
            accepted.value.map((generation) => [generation.id, generation]),
        );
        for (const generation of serverGenerations()) {
            byId.set(generation.id, generation);
        }

        return [...byId.values()].sort((a, b) => b.id - a.id);
    });
    const hasPendingUpdates = computed(() =>
        generations.value.some(needsGenerationRefresh),
    );
    let timer: ReturnType<typeof setTimeout> | undefined;
    let cancel: (() => void) | undefined;
    let paused = false;
    let mounted = false;

    function schedule() {
        clearTimeout(timer);
        if (
            mounted &&
            !paused &&
            visibility.value === 'visible' &&
            (hasPendingUpdates.value || statusError.value)
        ) {
            timer = setTimeout(refresh, 3000);
        }
    }

    function refresh() {
        clearTimeout(timer);
        paused = false;
        if (!mounted || cancel) return;

        function refreshFailed() {
            statusError.value =
                'Could not refresh generations. Retrying shortly.';
            return false as const;
        }

        router.reload({
            only: ['generations', 'creditBalance', 'gettingStartedOpen'],
            headers:
                currentGenerationId.value === null
                    ? undefined
                    : {
                          'X-Current-Generation': String(
                              currentGenerationId.value,
                          ),
                      },
            onCancelToken: (token) => {
                cancel = () => token.cancel();
            },
            onSuccess: () => {
                statusError.value = '';
                const ids = new Set(serverGenerations().map(({ id }) => id));
                accepted.value = accepted.value.filter(
                    ({ id }) => !ids.has(id),
                );
            },
            onHttpException: refreshFailed,
            onNetworkError: refreshFailed,
            onFinish: () => {
                cancel = undefined;
                schedule();
            },
        });
    }

    function cancelRefresh() {
        paused = true;
        clearTimeout(timer);
        cancel?.();
        cancel = undefined;
    }

    onMounted(() => {
        mounted = true;
        schedule();
        watch(visibility, (tab) => {
            if (
                tab === 'visible' &&
                !paused &&
                (hasPendingUpdates.value || statusError.value)
            ) {
                refresh();
            } else {
                clearTimeout(timer);
            }
        });
    });

    onBeforeUnmount(() => {
        mounted = false;
        cancelRefresh();
    });

    function track(generation: GenerationResult) {
        accepted.value = [
            generation,
            ...accepted.value.filter(({ id }) => id !== generation.id),
        ];
    }

    return { generations, statusError, track, refresh, cancelRefresh };
}
