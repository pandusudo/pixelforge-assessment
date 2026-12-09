import { router } from '@inertiajs/vue3';
import { onUnmounted, ref } from 'vue';
import type { CreditBalance } from '@/composables/useCreditBalance';
import type { Estimate, Pricing, Quality, Size } from '@/lib/generationPricing';
import type { GenerationResult } from '@/types/generation';

export const maxPromptLength = 2000;
const unavailableMessage =
    'Unable to confirm your submission. Retry to check the same request.';

type GenerationRequest = {
    prompt: string;
    size: Size;
    quality: Quality;
    reference_images: string[];
    estimate: Estimate | null;
};

export function useGenerationSubmission() {
    const isGenerating = ref(false);
    const isRetryCoolingDown = ref(false);
    const promptError = ref('');
    const canRetry = ref(false);
    const formError = ref('');
    const updatedPricing = ref<Pricing | null>(null);
    const pendingEstimate = ref<Estimate | null>(null);
    const request = new AbortController();
    let submissionId: string | undefined;
    let retryTimer: ReturnType<typeof setTimeout> | undefined;

    function resetSubmission() {
        submissionId = undefined;
        canRetry.value = false;
        pendingEstimate.value = null;
        formError.value = '';
    }

    async function submitGeneration(submission: GenerationRequest) {
        if (
            !submission.prompt ||
            Array.from(submission.prompt).length > maxPromptLength ||
            isGenerating.value ||
            isRetryCoolingDown.value
        ) {
            return;
        }

        const csrfToken = document.cookie
            .split('; ')
            .find((cookie) => cookie.startsWith('XSRF-TOKEN='))
            ?.slice('XSRF-TOKEN='.length);

        isGenerating.value = true;
        promptError.value = '';
        formError.value = '';

        try {
            submissionId ??= crypto.randomUUID();
            const response = await fetch('/generate', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(csrfToken ?? ''),
                },
                body: JSON.stringify({
                    ...submission,
                    submission_id: submissionId,
                }),
                signal: request.signal,
            });
            const body = await response.json();
            canRetry.value = body.code === 'submission_unconfirmed';

            if (body.code === 'insufficient_credit' && body.creditBalance) {
                router.replaceProp(
                    'creditBalance',
                    body.creditBalance as CreditBalance,
                );
            }

            if (response.status === 202) {
                resetSubmission();
                return body.generation as GenerationResult;
            } else if (
                response.status === 409 &&
                body.pricing &&
                body.estimate
            ) {
                updatedPricing.value = body.pricing;
                pendingEstimate.value = body.estimate;
            } else if (response.status === 422) {
                promptError.value = body.errors?.prompt?.[0] ?? '';
                if (!promptError.value) {
                    formError.value =
                        body.message ?? 'Check your inputs and try again.';
                }
            } else {
                formError.value = body.message ?? unavailableMessage;
                const seconds = Number(response.headers.get('Retry-After'));
                if (Number.isFinite(seconds) && seconds > 0) {
                    isRetryCoolingDown.value = true;
                    retryTimer = setTimeout(
                        () => {
                            isRetryCoolingDown.value = false;
                        },
                        Math.min(seconds * 1000, 2_147_483_647),
                    );
                }
            }
        } catch {
            if (!request.signal.aborted) {
                canRetry.value = true;
                formError.value = unavailableMessage;
            }
        } finally {
            isGenerating.value = false;
            if (!request.signal.aborted) {
                router.reload({ only: ['creditBalance'] });
            }
        }
    }

    onUnmounted(() => {
        request.abort();
        clearTimeout(retryTimer);
    });

    return {
        isGenerating,
        isRetryCoolingDown,
        canRetry,
        promptError,
        formError,
        updatedPricing,
        pendingEstimate,
        resetSubmission,
        submitGeneration,
    };
}
