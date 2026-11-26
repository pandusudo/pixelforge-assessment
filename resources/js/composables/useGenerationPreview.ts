import { onUnmounted, ref } from 'vue';

export const maxPromptLength = 2000;
const unavailableMessage = 'Prompt moderation is unavailable. Try again shortly.';

export function useGenerationPreview() {
    const preview = ref<{ prompt: string; referenceCount: number } | null>(null);
    const isGenerating = ref(false);
    const promptError = ref('');
    const moderationRequest = new AbortController();

    async function generatePreview(
        submittedPrompt: string,
        submittedReferenceCount: number,
    ) {
        if (
            !submittedPrompt ||
            Array.from(submittedPrompt).length > maxPromptLength ||
            isGenerating.value
        ) {
            return;
        }

        const csrfToken = document.cookie
            .split('; ')
            .find((cookie) => cookie.startsWith('XSRF-TOKEN='))
            ?.slice('XSRF-TOKEN='.length);

        isGenerating.value = true;
        promptError.value = '';
        preview.value = null;

        try {
            const response = await fetch('/generate/moderation', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(csrfToken ?? ''),
                },
                body: JSON.stringify({ prompt: submittedPrompt }),
                signal: moderationRequest.signal,
            });

            if (response.status === 204) {
                preview.value = {
                    prompt: submittedPrompt,
                    referenceCount: submittedReferenceCount,
                };
            } else if (response.status === 422) {
                const body = await response.json();
                promptError.value =
                    body.errors?.prompt?.[0] ?? 'Edit your prompt and try again.';
            } else if (response.status === 429) {
                promptError.value = 'Too many requests. Try again in a moment.';
            } else {
                promptError.value = unavailableMessage;
            }
        } catch {
            if (!moderationRequest.signal.aborted) {
                promptError.value = unavailableMessage;
            }
        } finally {
            isGenerating.value = false;
        }
    }

    onUnmounted(() => moderationRequest.abort());

    return { preview, isGenerating, promptError, generatePreview };
}
