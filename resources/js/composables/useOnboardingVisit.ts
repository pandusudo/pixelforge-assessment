import { router, useHttp } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';

export function useOnboardingVisit(
    task: 'history' | 'usage',
    shouldRecord: () => boolean,
) {
    const recorded = ref(false);
    const request = useHttp<
        Record<string, never>,
        { gettingStartedOpen: boolean; recorded: boolean }
    >({});
    onMounted(async () => {
        if (!shouldRecord()) return;

        try {
            const result = await request.patch(
                `/generate/onboarding/tasks/${task}`,
            );
            recorded.value = result?.recorded === true;
            if (result?.gettingStartedOpen === false)
                router.reload({ only: ['gettingStartedOpen'] });
        } catch {
            // A later visit can record this task if the request failed.
        }
    });
    return recorded;
}
