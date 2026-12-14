<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, ArrowUpRight } from '@lucide/vue';
import DashboardPage from '@/components/DashboardPage.vue';
import CreditGrantDialog from '@/components/admin/CreditGrantDialog.vue';
import Pagination from '@/components/admin/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { formatReportDate } from '@/lib/adminReport';
import { formatUsd } from '@/lib/formatUsd';
import { generations } from '@/routes/admin';
import { show as generationDetail } from '@/routes/admin/generation-details';
import { index as users } from '@/routes/admin/users';
import { grant as grantAdmin } from '@/routes/admin/users/admin-access';
import type { AdminAccount, AdminPage } from '@/types/admin';

defineProps<{
    account: AdminAccount & { isAdmin: boolean };
    activity: {
        total: number;
        firstGeneration: string | null;
        lastGeneration: string | null;
    };
    balance: { available: string; reserved: string };
    creditGrantLimits: { maxCents: number; dailyMaxCents: number };
    creditActivity: AdminPage<{
        id: string;
        date: string;
        kind: 'demo-top-up' | 'reserved' | 'debited' | 'admin-grant';
        amount: string;
        generationId: number | null;
        adminId: number | null;
        adminName: string | null;
        reason: string | null;
    }>;
}>();

const creditLabels = {
    'demo-top-up': 'Demo top-up',
    reserved: 'Reserved',
    debited: 'Debited',
    'admin-grant': 'Admin credit grant',
};
</script>

<template>
    <Head :title="`${account.name} · Admin Users`" />
    <DashboardPage :title="account.name" class="space-y-5">
        <template #actions>
            <Button as-child variant="ghost" size="sm">
                <Link :href="users()"
                    ><ArrowLeft aria-hidden="true" /> Users</Link
                >
            </Button>
        </template>

        <div class="grid gap-3 lg:grid-cols-3">
            <section
                aria-labelledby="account-detail"
                class="studio-panel p-4 sm:p-5"
            >
                <h2 id="account-detail" class="font-semibold">Account</h2>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">User ID</dt>
                        <dd class="tabular-nums">{{ account.id }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">Email</dt>
                        <dd class="min-w-0 text-right wrap-anywhere">
                            {{ account.email }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">Registered (UTC)</dt>
                        <dd>{{ formatReportDate(account.registeredAt) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">Verification</dt>
                        <dd>
                            <Badge
                                :variant="
                                    account.verified ? 'secondary' : 'outline'
                                "
                                >{{
                                    account.verified ? 'Verified' : 'Unverified'
                                }}</Badge
                            >
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">Role</dt>
                        <dd>
                            <Badge
                                :variant="
                                    account.isAdmin ? 'secondary' : 'outline'
                                "
                                >{{ account.isAdmin ? 'Admin' : 'User' }}</Badge
                            >
                        </dd>
                    </div>
                </dl>
                <Dialog v-if="!account.isAdmin">
                    <DialogTrigger as-child>
                        <Button class="mt-4" size="sm" variant="outline"
                            >Make admin</Button
                        >
                    </DialogTrigger>
                    <DialogContent>
                        <Form
                            v-bind="grantAdmin.form(account.id)"
                            :options="{ preserveScroll: true }"
                            class="space-y-5"
                            v-slot="{ processing }"
                        >
                            <DialogHeader>
                                <DialogTitle>Grant admin access?</DialogTitle>
                                <DialogDescription class="wrap-anywhere">
                                    {{ account.name }} ({{ account.email }})
                                    will be able to view admin reports and grant
                                    admin access to other users.
                                    <template v-if="!account.verified">
                                        This user must verify their email before
                                        entering the admin dashboard.</template
                                    >
                                </DialogDescription>
                            </DialogHeader>
                            <DialogFooter>
                                <DialogClose as-child>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        :disabled="processing"
                                        >Cancel</Button
                                    >
                                </DialogClose>
                                <Button type="submit" :disabled="processing"
                                    >Grant admin access</Button
                                >
                            </DialogFooter>
                        </Form>
                    </DialogContent>
                </Dialog>
            </section>

            <section
                aria-labelledby="account-activity"
                class="studio-panel p-4 sm:p-5"
            >
                <h2 id="account-activity" class="font-semibold">
                    Generation activity
                </h2>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">Total generations</dt>
                        <dd class="tabular-nums">
                            {{ activity.total.toLocaleString('en-US') }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">
                            First submission (UTC)
                        </dt>
                        <dd class="text-right">
                            {{
                                formatReportDate(activity.firstGeneration, true)
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">
                            Latest submission (UTC)
                        </dt>
                        <dd class="text-right">
                            {{
                                formatReportDate(activity.lastGeneration, true)
                            }}
                        </dd>
                    </div>
                </dl>
                <Link
                    :href="generations({ query: { user: account.id } })"
                    class="mt-4 inline-flex items-center gap-1.5 rounded-sm text-sm font-medium text-primary hover:underline"
                >
                    View generations
                    <ArrowUpRight class="size-4" aria-hidden="true" />
                </Link>
            </section>

            <section
                aria-labelledby="account-balance"
                class="studio-panel p-4 sm:p-5"
            >
                <h2 id="account-balance" class="font-semibold">
                    Credit balance
                </h2>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">Available</dt>
                        <dd class="font-semibold tabular-nums">
                            {{ formatUsd(balance.available) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">Reserved</dt>
                        <dd class="font-semibold tabular-nums">
                            {{ formatUsd(balance.reserved) }}
                        </dd>
                    </div>
                </dl>
                <CreditGrantDialog
                    :key="account.id"
                    :account="account"
                    :limits="creditGrantLimits"
                />
            </section>
        </div>

        <section
            aria-labelledby="account-credit-activity"
            class="studio-panel overflow-hidden"
        >
            <h2
                id="account-credit-activity"
                class="border-b px-4 py-3 font-semibold"
            >
                Credit activity
            </h2>
            <div v-if="creditActivity.data.length" class="overflow-x-auto">
                <table class="w-full min-w-[30rem] text-sm">
                    <thead class="bg-muted/60">
                        <tr>
                            <th
                                scope="col"
                                class="px-4 py-3 text-left font-medium"
                            >
                                Date (UTC)
                            </th>
                            <th
                                scope="col"
                                class="px-4 py-3 text-left font-medium"
                            >
                                Activity
                            </th>
                            <th
                                scope="col"
                                class="px-4 py-3 text-left font-medium"
                            >
                                Details
                            </th>
                            <th
                                scope="col"
                                class="px-4 py-3 text-right font-medium"
                            >
                                Amount
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="entry in creditActivity.data"
                            :key="entry.id"
                        >
                            <td class="px-4 py-3 text-muted-foreground">
                                {{ formatReportDate(entry.date, true) }}
                            </td>
                            <td class="px-4 py-3">
                                <Badge variant="outline">{{
                                    creditLabels[entry.kind]
                                }}</Badge>
                            </td>
                            <td class="px-4 py-3">
                                <Link
                                    v-if="entry.generationId !== null"
                                    :href="generationDetail(entry.generationId)"
                                    class="rounded-sm font-medium text-primary tabular-nums hover:underline"
                                    >#{{ entry.generationId }}</Link
                                >
                                <div
                                    v-else-if="entry.adminId !== null"
                                    class="max-w-xs space-y-1 wrap-anywhere"
                                >
                                    <p>{{ entry.reason }}</p>
                                    <p class="text-xs text-muted-foreground">
                                        Granted by
                                        {{
                                            entry.adminName ??
                                            `Admin #${entry.adminId}`
                                        }}
                                    </p>
                                </div>
                                <span v-else class="text-muted-foreground"
                                    >—</span
                                >
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                {{ formatUsd(entry.amount) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p
                v-else
                class="px-4 py-10 text-center text-sm text-muted-foreground"
            >
                No credit activity for this account.
            </p>
            <Pagination :page="creditActivity" label="entries" />
        </section>
    </DashboardPage>
</template>
