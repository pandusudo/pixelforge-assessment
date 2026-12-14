<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import DashboardPage from '@/components/DashboardPage.vue';
import Pagination from '@/components/admin/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatReportDate } from '@/lib/adminReport';
import { index as usersRoute, show as userDetail } from '@/routes/admin/users';
import type { AdminAccount, AdminPage } from '@/types/admin';

const props = defineProps<{ search: string; users: AdminPage<AdminAccount> }>();
const search = ref(props.search);

function searchUsers() {
    router.get(
        usersRoute.url({ query: { q: search.value.trim() || undefined } }),
    );
}
</script>

<template>
    <Head title="Admin Users" />
    <DashboardPage title="Users">
        <form
            class="studio-panel flex flex-wrap items-end gap-3 p-4"
            @submit.prevent="searchUsers"
        >
            <label
                class="grid min-w-0 flex-1 gap-1.5 text-sm font-medium sm:max-w-sm"
            >
                Find a user
                <Input
                    v-model="search"
                    type="search"
                    maxlength="255"
                    placeholder="Name or email"
                />
            </label>
            <Button type="submit">Search</Button>
            <Button v-if="props.search" as-child variant="ghost"
                ><Link :href="usersRoute()">Clear</Link></Button
            >
        </form>

        <section aria-label="User results" class="studio-panel overflow-hidden">
            <div v-if="users.data.length" class="overflow-x-auto">
                <table class="w-full min-w-[34rem] text-sm">
                    <thead class="bg-muted/60 text-left">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-medium">
                                Name
                            </th>
                            <th scope="col" class="px-4 py-3 font-medium">
                                Email
                            </th>
                            <th scope="col" class="px-4 py-3 font-medium">
                                Registered (UTC)
                            </th>
                            <th scope="col" class="px-4 py-3 font-medium">
                                Verification
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="account in users.data" :key="account.id">
                            <td class="px-4 py-3">
                                <Link
                                    :href="userDetail(account.id)"
                                    class="rounded-sm font-medium text-primary hover:underline"
                                    >{{ account.name }}</Link
                                >
                            </td>
                            <td class="px-4 py-3 text-muted-foreground">
                                {{ account.email }}
                            </td>
                            <td
                                class="px-4 py-3 whitespace-nowrap text-muted-foreground"
                            >
                                {{ formatReportDate(account.registeredAt) }}
                            </td>
                            <td class="px-4 py-3">
                                <Badge
                                    :variant="
                                        account.verified
                                            ? 'secondary'
                                            : 'outline'
                                    "
                                    >{{
                                        account.verified
                                            ? 'Verified'
                                            : 'Unverified'
                                    }}</Badge
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p
                v-else
                class="px-4 py-10 text-center text-sm text-muted-foreground"
            >
                No users match this search.
            </p>
            <Pagination :page="users" label="users" />
        </section>
    </DashboardPage>
</template>
