<script setup lang="ts">
import Pagination from '@/components/admin/Pagination.vue';
import type { AdminPage } from '@/types/admin';
import { useOnboardingVisit } from '@/composables/useOnboardingVisit';
import { Head } from '@inertiajs/vue3';
import OnboardingGuide from '@/components/OnboardingGuide.vue';
import DashboardPage from '@/components/DashboardPage.vue';
import CreditCheckout from '@/components/CreditCheckout.vue';
import { useCreditBalance } from '@/composables/useCreditBalance';
import { formatUsd } from '@/lib/formatUsd';
const creditBalance = useCreditBalance();
const props = defineProps<{
    recordOnboardingVisit: boolean;
    totalSpent: string;
    billedCount: number;
    charges: AdminPage<{
        id: number;
        date: string;
        prompt: string;
        actualCost: string;
    }>;
}>();
const showGuide = useOnboardingVisit(
    'usage',
    () => props.recordOnboardingVisit,
);

const usageGuideSteps = [
    {
        target: 'usage-available',
        title: 'Available credit',
        text: 'This is the credit you can use to generate images right now. You can also see it at the bottom of the navigation menu.',
    },
    {
        target: 'usage-reserved',
        title: 'Reserved credit',
        text: 'Credit is held while a generation is in progress. If it succeeds, you pay the actual cost. If it fails, the hold is released.',
    },
    {
        target: 'usage-charges',
        title: 'Generation charges',
        text: 'See what each successful generation cost. Total spent and Billed images summarize these charges. This list is empty until your first billed image.',
    },
] as const;
</script>

<template>
    <Head title="Usage" />

    <DashboardPage title="Usage">
        <OnboardingGuide
            v-if="showGuide && creditBalance"
            :steps="usageGuideSteps"
            finish-label="Done"
            focus-target-on-finish
        />
        <template #actions>
            <CreditCheckout v-if="creditBalance" />
        </template>

        <dl class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <div
                v-if="creditBalance"
                data-onboarding-target="usage-available"
                class="studio-panel min-w-0 p-3 sm:p-4"
            >
                <dt class="text-sm text-muted-foreground">Available credit</dt>
                <dd
                    class="mt-2 text-lg font-semibold wrap-anywhere text-primary tabular-nums sm:text-xl"
                >
                    {{ formatUsd(creditBalance.available) }}
                </dd>
            </div>
            <div
                v-if="creditBalance"
                data-onboarding-target="usage-reserved"
                class="studio-panel min-w-0 p-3 sm:p-4"
            >
                <dt class="text-sm text-muted-foreground">Reserved credit</dt>
                <dd
                    class="mt-2 text-lg font-semibold wrap-anywhere tabular-nums sm:text-xl"
                >
                    {{ formatUsd(creditBalance.reserved) }}
                </dd>
            </div>
            <div class="studio-panel min-w-0 p-3 sm:p-4">
                <dt class="text-sm text-muted-foreground">Total spent</dt>
                <dd
                    class="mt-2 text-lg font-semibold wrap-anywhere tabular-nums sm:text-xl"
                >
                    {{ formatUsd(totalSpent) }}
                    <span class="text-xs text-muted-foreground">USD</span>
                </dd>
            </div>
            <div class="studio-panel min-w-0 p-3 sm:p-4">
                <dt class="text-sm text-muted-foreground">Billed images</dt>
                <dd
                    class="mt-2 text-lg font-semibold wrap-anywhere tabular-nums sm:text-xl"
                >
                    {{ billedCount }}
                </dd>
            </div>
        </dl>

        <section
            aria-labelledby="charges-heading"
            class="studio-panel overflow-hidden"
        >
            <header
                data-onboarding-target="usage-charges"
                tabindex="-1"
                class="border-b px-4 py-3"
            >
                <h2 id="charges-heading" class="font-semibold">
                    Generation charges
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Only successful generations are billed.
                </p>
            </header>
            <div class="overflow-x-auto">
                <table
                    aria-labelledby="charges-heading"
                    class="w-full table-fixed text-left text-sm"
                >
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th
                                scope="col"
                                class="w-[27%] px-2 py-2.5 font-medium sm:w-36 sm:px-4"
                            >
                                Date
                            </th>
                            <th
                                scope="col"
                                class="px-2 py-2.5 font-medium sm:px-4"
                            >
                                Prompt
                            </th>
                            <th
                                scope="col"
                                class="w-[28%] px-2 py-2.5 text-right font-medium sm:w-32 sm:px-4"
                            >
                                Cost (USD)
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-if="charges.data.length === 0">
                            <td
                                colspan="3"
                                class="px-4 py-3 text-muted-foreground"
                            >
                                No generation charges yet.
                            </td>
                        </tr>
                        <tr
                            v-for="generation in charges.data"
                            :key="generation.id"
                        >
                            <td
                                class="px-2 py-3 align-top wrap-anywhere text-muted-foreground sm:px-4"
                            >
                                {{ generation.date }}
                            </td>
                            <td
                                class="px-2 py-3 align-top wrap-anywhere sm:px-4"
                            >
                                <p
                                    :class="{
                                        'line-clamp-2':
                                            generation.prompt.length > 100,
                                    }"
                                >
                                    {{ generation.prompt }}
                                </p>
                                <details
                                    v-if="generation.prompt.length > 100"
                                    class="mt-1 text-xs"
                                >
                                    <summary
                                        class="cursor-pointer text-muted-foreground hover:text-foreground"
                                    >
                                        Full prompt
                                    </summary>
                                    <p class="mt-2 text-sm whitespace-pre-wrap">
                                        {{ generation.prompt }}
                                    </p>
                                </details>
                            </td>
                            <td
                                class="px-2 py-3 text-right align-top font-medium wrap-anywhere tabular-nums sm:px-4"
                            >
                                {{ formatUsd(generation.actualCost) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <Pagination :page="charges" label="charges" />
            </div>
        </section>
    </DashboardPage>
</template>
