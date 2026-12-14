<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, RefreshCw } from '@lucide/vue';
import DashboardPage from '@/components/DashboardPage.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatReportDate } from '@/lib/adminReport';
import { formatUsd } from '@/lib/formatUsd';
import { generations } from '@/routes/admin';
import { refresh } from '@/routes/admin/generation-details';
import { show as userDetail } from '@/routes/admin/users';

defineProps<{
    generation: {
        id: number;
        owner: { id: number; name: string };
        submittedAt: string;
        providerUpdatedAt: string | null;
        status: string;
        quality: string | null;
        submissionId: string | null;
        providerId: string | null;
        errorCode: string | null;
        providerCost: string | null;
        creditsUsed: string | null;
        creditsReserved: string;
        delayed: boolean;
        missingCost: boolean;
        canCheckStatus: boolean;
    };
}>();
</script>

<template>
    <Head :title="`Generation #${generation.id} · Admin`" />
    <DashboardPage :title="`Generation #${generation.id}`">
        <template #actions>
            <Button as-child variant="ghost" size="sm">
                <Link :href="generations()"
                    ><ArrowLeft aria-hidden="true" /> Generations</Link
                >
            </Button>
        </template>

        <div class="grid items-start gap-3 lg:grid-cols-2">
            <section
                aria-labelledby="generation-submission"
                class="studio-panel min-w-0 p-4 sm:p-5"
            >
                <h2 id="generation-submission" class="font-semibold">
                    Submission
                </h2>
                <dl
                    class="mt-4 grid grid-cols-[minmax(0,auto)_minmax(0,1fr)] items-start gap-x-4 gap-y-3 text-sm"
                >
                    <dt class="text-muted-foreground">User</dt>
                    <dd class="min-w-0 text-right wrap-anywhere">
                        <Link
                            :href="userDetail(generation.owner.id)"
                            class="rounded-sm font-medium text-primary hover:underline"
                            >{{ generation.owner.name }}</Link
                        >
                    </dd>
                    <dt class="text-muted-foreground">Status</dt>
                    <dd class="flex flex-wrap justify-end gap-1.5">
                        <Badge
                            :variant="
                                generation.status === 'succeeded'
                                    ? 'secondary'
                                    : 'outline'
                            "
                            class="capitalize"
                            >{{
                                generation.status === 'review'
                                    ? 'Needs review'
                                    : generation.status
                            }}</Badge
                        >
                        <Badge v-if="generation.delayed" variant="outline"
                            >Delayed</Badge
                        >
                        <Badge v-if="generation.missingCost" variant="outline"
                            >Missing cost</Badge
                        >
                    </dd>
                    <dt class="text-muted-foreground">Submitted (UTC)</dt>
                    <dd class="text-right">
                        {{ formatReportDate(generation.submittedAt, true) }}
                    </dd>
                    <dt class="text-muted-foreground">
                        Provider updated (UTC)
                    </dt>
                    <dd class="text-right">
                        {{
                            formatReportDate(generation.providerUpdatedAt, true)
                        }}
                    </dd>
                    <dt class="text-muted-foreground">Quality</dt>
                    <dd class="text-right capitalize">
                        {{ generation.quality ?? '—' }}
                    </dd>
                    <dt class="text-muted-foreground">Submission ID</dt>
                    <dd class="text-right wrap-anywhere">
                        {{ generation.submissionId ?? '—' }}
                    </dd>
                    <dt class="text-muted-foreground">Pixelforge ID</dt>
                    <dd class="text-right wrap-anywhere">
                        {{ generation.providerId ?? '—' }}
                    </dd>
                    <template v-if="generation.errorCode">
                        <dt class="text-muted-foreground">Error code</dt>
                        <dd class="text-right wrap-anywhere">
                            <code>{{ generation.errorCode }}</code>
                        </dd>
                    </template>
                </dl>
                <Form
                    v-if="generation.canCheckStatus"
                    v-bind="refresh.form(generation.id)"
                    :options="{ preserveScroll: true }"
                    class="mt-5"
                    v-slot="{ processing }"
                >
                    <Button
                        type="submit"
                        size="sm"
                        variant="outline"
                        :disabled="processing"
                    >
                        <RefreshCw
                            aria-hidden="true"
                            :class="{ 'motion-safe:animate-spin': processing }"
                        />
                        {{
                            processing
                                ? 'Checking status…'
                                : 'Check provider status'
                        }}
                    </Button>
                </Form>
                <p
                    v-else-if="
                        generation.status === 'review' && !generation.providerId
                    "
                    class="mt-5 text-sm text-muted-foreground"
                >
                    Use the submission ID to investigate. A provider status
                    check requires a Pixelforge ID.
                </p>
            </section>

            <section
                aria-labelledby="generation-cost"
                class="studio-panel p-4 sm:p-5"
            >
                <h2 id="generation-cost" class="font-semibold">
                    Cost & credits
                </h2>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">
                            Recorded Pixelforge cost
                        </dt>
                        <dd class="tabular-nums">
                            {{
                                generation.providerCost === null
                                    ? 'Unavailable'
                                    : formatUsd(generation.providerCost)
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">Credits reserved</dt>
                        <dd class="tabular-nums">
                            {{ formatUsd(generation.creditsReserved) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">Credits debited</dt>
                        <dd class="tabular-nums">
                            {{
                                generation.creditsUsed === null
                                    ? 'Unavailable'
                                    : formatUsd(generation.creditsUsed)
                            }}
                        </dd>
                    </div>
                </dl>
                <Link
                    :href="`${userDetail.url(generation.owner.id)}#account-credit-activity`"
                    class="mt-5 inline-block rounded-sm text-sm font-medium text-primary hover:underline"
                    >View credit activity</Link
                >
            </section>
        </div>
    </DashboardPage>
</template>
