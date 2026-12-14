<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import type { AdminPage } from '@/types/admin';

defineProps<{ page: Omit<AdminPage<unknown>, 'data'>; label: string }>();
</script>

<template>
    <nav
        v-if="page.total > 0"
        :aria-label="`${label} pages`"
        class="flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3"
    >
        <p class="text-sm text-muted-foreground">
            <template v-if="page.from !== null"
                >{{ page.from }}–{{ page.to }} of</template
            >
            {{ page.total }} {{ label }}
        </p>
        <div v-if="page.prev_page_url || page.next_page_url" class="flex gap-2">
            <Button
                v-if="page.prev_page_url"
                as-child
                size="sm"
                variant="outline"
            >
                <Link :href="page.prev_page_url">Previous</Link>
            </Button>
            <Button
                v-if="page.next_page_url"
                as-child
                size="sm"
                variant="outline"
            >
                <Link :href="page.next_page_url">Next</Link>
            </Button>
        </div>
    </nav>
</template>
