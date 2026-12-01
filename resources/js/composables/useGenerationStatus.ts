import { useDocumentVisibility } from '@vueuse/core';
import { computed, onMounted, ref, watch } from 'vue';
import { show } from '@/routes/generations';
import { isGenerationActive, type GenerationResult } from '@/types/generation';

export function useGenerationStatus(initial: GenerationResult | null) {
    const result = ref(initial);
    const visibility = useDocumentVisibility();
    const statusError = ref('');
    const waiting = computed(() => isGenerationActive(result.value));

    onMounted(() => {
        watch(
            [() => result.value?.id, waiting, visibility],
            ([id, active, tab], _previous, onCleanup) => {
                if (id === undefined || !active || tab !== 'visible') {
                    return;
                }

                const url = show.url(id);
                let disposed = false;
                let nextPoll: ReturnType<typeof setTimeout>;
                let request: AbortController;

                async function poll() {
                    request = new AbortController();
                    const timeout = setTimeout(() => request.abort(), 10_000);
                    let retry = true;

                    try {
                        const response = await fetch(url, {
                            headers: { Accept: 'application/json' },
                            signal: request.signal,
                        });

                        if ([401, 403, 404, 419].includes(response.status)) {
                            retry = false;
                            if (!disposed) {
                                statusError.value =
                                    'Status is unavailable. Reopen this page to check again.';
                            }
                            return;
                        }

                        if (!response.ok) {
                            throw new Error('Status request failed');
                        }

                        const current: GenerationResult = await response.json();
                        if (!disposed) {
                            result.value = current;
                            statusError.value = '';
                            retry = isGenerationActive(current);
                        }
                    } catch {
                        if (!disposed) {
                            statusError.value =
                                'Could not refresh the status. Retrying shortly.';
                        }
                    } finally {
                        clearTimeout(timeout);
                        if (!disposed && retry) {
                            nextPoll = setTimeout(poll, 3000);
                        }
                    }
                }

                onCleanup(() => {
                    disposed = true;
                    clearTimeout(nextPoll);
                    request.abort();
                });

                void poll();
            },
            { immediate: true },
        );
    });

    function track(generation: GenerationResult) {
        statusError.value = '';
        result.value = generation;
    }

    return { result, waiting, statusError, track };
}
