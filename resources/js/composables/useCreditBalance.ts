import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

export type CreditBalance = { available: string; reserved: string };

export function useCreditBalance() {
    const page = usePage<{ creditBalance: CreditBalance | null }>();

    return computed(() => page.props.creditBalance);
}
