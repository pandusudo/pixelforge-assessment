<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Wallet } from '@lucide/vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useCreditBalance } from '@/composables/useCreditBalance';
import { formatUsd } from '@/lib/formatUsd';
import { usage } from '@/routes';
import type { BreadcrumbItem } from '@/types';

const creditBalance = useCreditBalance();

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);
</script>

<template>
    <header
        class="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/70 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4"
    >
        <div class="flex items-center gap-2">
            <SidebarTrigger class="-ml-1" />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </template>
        </div>
        <Link
            v-if="creditBalance"
            :href="usage()"
            class="ml-auto inline-flex shrink-0 items-center gap-2 rounded-md px-2 py-1 text-sm font-medium tabular-nums hover:bg-accent"
            :aria-label="`Credit balance: ${formatUsd(creditBalance.available)}. View Usage.`"
        >
            <Wallet class="size-4" aria-hidden="true" />
            <span class="hidden sm:inline">Credit balance</span>
            <span>{{ formatUsd(creditBalance.available) }}</span>
        </Link>
    </header>
</template>
