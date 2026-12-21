import { router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, type Ref } from 'vue';
import { useStatusPolling } from '@/composables/useStatusPolling';
import {
    needsGenerationRefresh,
    type GenerationResult,
} from '@/types/generation';

export function generationBillingChanged(
    before: GenerationResult[],
    after: GenerationResult[],
) {
    const previous = new Map(
        before.map((generation) => [generation.id, generation]),
    );

    return (
        after.some((generation) => {
            const old = previous.get(generation.id);
            return (
                old !== undefined &&
                (old.status !== generation.status ||
                    old.actualCost !== generation.actualCost)
            );
        }) ||
        before.some(
            (generation) =>
                needsGenerationRefresh(generation) &&
                !after.some(({ id }) => generation.id === id),
        )
    );
}

export function useGenerationStatus(
    serverGenerations: () => GenerationResult[],
    currentGenerationId: Readonly<Ref<number | null>>,
) {
    const accepted = ref<GenerationResult[]>([]);
    const statusError = ref('');
    const paused = ref(false);
    let cancel: (() => void) | undefined;
    const generations = computed(() => {
        const byId = new Map(
            accepted.value.map((generation) => [generation.id, generation]),
        );
        for (const generation of serverGenerations()) {
            byId.set(generation.id, generation);
        }

        return [...byId.values()].sort((a, b) => b.id - a.id);
    });

    const polling = useStatusPolling(
        () =>
            !paused.value &&
            (generations.value.some(needsGenerationRefresh) ||
                !!statusError.value),
        (finish, manual) => {
            const before = generations.value;
            const refreshFailed = () => {
                statusError.value = 'Could not refresh generations.';
                return false as const;
            };

            router.reload({
                only: manual
                    ? ['generations', 'creditBalance', 'gettingStartedOpen']
                    : ['generations'],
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
                    const ids = new Set(
                        serverGenerations().map(({ id }) => id),
                    );
                    accepted.value = accepted.value.filter(
                        ({ id }) => !ids.has(id),
                    );
                    if (
                        !manual &&
                        generationBillingChanged(before, generations.value)
                    ) {
                        router.reload({
                            only: ['creditBalance', 'gettingStartedOpen'],
                        });
                    }
                },
                onHttpException: refreshFailed,
                onNetworkError: refreshFailed,
                onFinish: () => {
                    cancel = undefined;
                    finish();
                },
            });
        },
    );

    function cancelRefresh() {
        paused.value = true;
        cancel?.();
    }

    onBeforeUnmount(cancelRefresh);

    function track(generation: GenerationResult) {
        accepted.value = [
            generation,
            ...accepted.value.filter(({ id }) => id !== generation.id),
        ];
    }

    return {
        generations,
        statusError,
        track,
        cancelRefresh,
        refresh: () => {
            paused.value = false;
            polling.refresh();
        },
    };
}
