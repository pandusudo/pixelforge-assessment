<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Check, Sparkles } from '@lucide/vue';
import { computed, ref } from 'vue';
import DashboardPage from '@/components/DashboardPage.vue';
import { Button } from '@/components/ui/button';
import { useStatusPolling } from '@/composables/useStatusPolling';
import { formatUsd } from '@/lib/formatUsd';
import { generate, history, usage } from '@/routes';

const items = [
    {
        id: 'generation',
        title: 'Create your first generation',
        text: 'Turn a prompt into your first image.',
        action: 'Create image',
        href: generate({ query: { guide: 'first-generation' } }),
    },
    {
        id: 'usage',
        title: 'Check your credit balance',
        text: 'See your available credit and generation costs.',
        action: 'Open Usage',
        href: usage(),
    },
    {
        id: 'history',
        title: 'Explore History',
        text: 'Find and revisit your generations.',
        action: 'Open History',
        href: history(),
    },
] as const;
type Task = (typeof items)[number]['id'];

const props = defineProps<{
    tasks: Record<Task, 'pending' | 'complete' | 'skipped'>;
    credit: string;
    processing: boolean;
}>();
const progress = computed(
    () => items.filter(({ id }) => props.tasks[id] !== 'pending').length,
);
const progressLabel = computed(
    () => `${progress.value} of ${items.length} tasks resolved`,
);
const saving = ref(false);
const error = ref('');
const { refresh } = useStatusPolling(
    () => props.processing,
    (finish) =>
        router.reload({
            only: ['tasks', 'processing', 'gettingStartedOpen'],
            onFinish: finish,
        }),
);

function skip(task: Task) {
    if (saving.value) return;
    saving.value = true;
    error.value = '';
    const fail = () => {
        error.value = 'Could not skip this task. Try again.';
        return false as const;
    };
    router.patch(
        `/dashboard/getting-started/tasks/${task}/skip`,
        {},
        {
            preserveScroll: true,
            onError: fail,
            onNetworkError: fail,
            onHttpException: fail,
            onFinish: () => {
                saving.value = false;
            },
        },
    );
}
</script>

<template>
    <Head title="Getting Started" />
    <DashboardPage title="Getting Started" class="max-w-3xl">
        <Button v-if="processing" variant="outline" size="sm" @click="refresh"
            >Refresh status</Button
        >
        <div class="studio-panel flex items-center gap-4 p-4 sm:p-5">
            <span
                class="grid size-11 shrink-0 place-items-center rounded-xl bg-primary/15 text-primary"
            >
                <Sparkles class="size-5" aria-hidden="true" />
            </span>
            <p class="text-sm">
                Your account started with
                <strong>{{ formatUsd(credit) }} in free credits</strong> to
                create images.
            </p>
        </div>
        <section
            class="studio-panel space-y-3 p-4 sm:p-5"
            aria-labelledby="setup-tasks"
        >
            <div class="flex items-center justify-between gap-2">
                <h2 id="setup-tasks" class="font-semibold">Your first steps</h2>
                <p class="text-sm text-muted-foreground" role="status">
                    {{ progressLabel }}
                </p>
            </div>
            <div
                role="progressbar"
                aria-label="Getting Started progress"
                :aria-valuenow="progress"
                :aria-valuemax="items.length"
                :aria-valuetext="progressLabel"
                class="flex gap-1.5"
            >
                <span
                    v-for="segment in items.length"
                    :key="segment"
                    aria-hidden="true"
                    class="h-2 flex-1 rounded-full border motion-safe:transition-colors motion-safe:duration-150"
                    :class="
                        segment <= progress
                            ? 'border-primary bg-primary'
                            : 'border-border bg-muted'
                    "
                />
            </div>
            <ul class="divide-y">
                <li
                    v-for="item in items"
                    :key="item.id"
                    class="flex flex-wrap items-center justify-between gap-3 py-4"
                >
                    <div class="space-y-1">
                        <h3 class="text-sm font-semibold">{{ item.title }}</h3>
                        <p class="text-sm text-muted-foreground">
                            {{ item.text }}
                        </p>
                    </div>
                    <span
                        v-if="tasks[item.id] === 'complete'"
                        class="flex items-center gap-1 text-sm text-primary"
                        ><Check
                            class="size-4"
                            aria-hidden="true"
                        />Complete</span
                    >
                    <span
                        v-else-if="tasks[item.id] === 'skipped'"
                        class="text-sm text-muted-foreground"
                        >Skipped</span
                    >
                    <div v-else class="flex flex-wrap items-center gap-2">
                        <Button
                            variant="ghost"
                            size="sm"
                            :disabled="saving"
                            :aria-label="`Skip: ${item.title}`"
                            @click="skip(item.id)"
                            >Skip</Button
                        >
                        <span
                            v-if="
                                item.id === 'history' &&
                                tasks.generation === 'pending'
                            "
                            class="text-xs text-muted-foreground"
                            >After your first image</span
                        >
                        <Button v-else as-child size="sm"
                            ><Link :href="item.href">{{
                                item.action
                            }}</Link></Button
                        >
                    </div>
                </li>
            </ul>
            <p
                v-if="error"
                class="text-sm text-destructive-foreground"
                role="alert"
            >
                {{ error }}
            </p>
        </section>
        <Button as-child variant="outline"
            ><Link :href="generate()">Go to Generate</Link></Button
        >
    </DashboardPage>
</template>
