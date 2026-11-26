<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CircleAlert, Clock3, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { generate, history } from '@/routes';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'History', href: history() }],
    },
});

const statusStyles = {
    Queued: 'bg-muted text-muted-foreground',
    Succeeded: 'bg-primary/10 text-primary',
    Processing: 'bg-accent text-accent-foreground',
    Failed: 'bg-destructive/10 text-destructive-foreground',
};

const imagePlaceholders = {
    Queued: 'Waiting in queue',
    Processing: 'Generating image',
    Failed: 'No image available',
    Succeeded: 'Generation complete',
};

const props = defineProps<{
    generations: {
        id: number;
        prompt: string;
        date: string;
        status: keyof typeof statusStyles;
    }[];
}>();

const statuses = Object.keys(statusStyles);
const statusFilter = ref('All statuses');

const visibleGenerations = computed(() => {
    const selectedStatus = statusFilter.value;

    if (selectedStatus === 'All statuses') {
        return props.generations;
    }

    return props.generations.filter(
        (generation) => generation.status === selectedStatus,
    );
});
</script>

<template>
    <Head title="History" />

    <section class="mx-auto w-full max-w-6xl px-4 py-6 sm:px-8 sm:py-10">
        <header class="mb-8 flex flex-wrap items-start justify-between gap-4">
            <div class="space-y-2">
                <h1 class="text-3xl font-semibold tracking-tight">
                    Generation history
                </h1>
                <p class="text-sm text-muted-foreground">
                    Track the status of your image generations.
                </p>
            </div>
            <Button as-child>
                <Link :href="generate()">
                    <Plus />
                    New generation
                </Link>
            </Button>
        </header>

        <div class="mb-5 flex items-center justify-between gap-4">
            <p class="text-sm text-muted-foreground" role="status">
                {{ visibleGenerations.length }}
                {{
                    visibleGenerations.length === 1
                        ? 'generation'
                        : 'generations'
                }}
            </p>
            <Select v-model="statusFilter">
                <SelectTrigger
                    aria-label="Filter by status"
                    class="w-40 bg-card"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent align="end">
                    <SelectItem value="All statuses">All statuses</SelectItem>
                    <SelectItem
                        v-for="status in statuses"
                        :key="status"
                        :value="status"
                    >
                        {{ status }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>

        <p v-if="visibleGenerations.length === 0" class="text-sm text-muted-foreground">
            {{ statusFilter === 'All statuses' ? 'No generations yet.' : 'No generations match this status.' }}
        </p>

        <ul v-else class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
            <li
                v-for="generation in visibleGenerations"
                :key="generation.id"
                class="flex min-w-0 flex-col overflow-hidden rounded-xl border bg-card text-card-foreground"
            >
                <div
                    class="grid aspect-video place-items-center bg-muted/60 p-4 text-center text-muted-foreground"
                >
                    <div class="space-y-2">
                        <Clock3
                            v-if="generation.status !== 'Failed'"
                            class="mx-auto size-6"
                        />
                        <CircleAlert v-else class="mx-auto size-6" />
                        <p class="text-sm">
                            {{ imagePlaceholders[generation.status] }}
                        </p>
                    </div>
                </div>
                <div class="flex flex-1 flex-col gap-3 p-4">
                    <div class="flex items-center justify-between gap-2">
                        <span
                            class="rounded-full px-2.5 py-1 text-xs font-medium"
                            :class="statusStyles[generation.status]"
                        >
                            {{ generation.status }}
                        </span>
                        <span class="text-xs text-muted-foreground">{{
                            generation.date
                        }}</span>
                    </div>
                    <p class="flex-1 text-sm leading-relaxed">
                        {{ generation.prompt }}
                    </p>
                </div>
            </li>
        </ul>
    </section>
</template>
