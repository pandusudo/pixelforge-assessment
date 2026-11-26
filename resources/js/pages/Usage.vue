<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Image, Wallet } from '@lucide/vue';
import { generations } from '@/lib/demo-generations';
import { usage } from '@/routes';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Usage', href: usage() }],
    },
});

const billedGenerations = generations.filter(
    (generation) => generation.status === 'Succeeded',
);
</script>

<template>
    <Head title="Usage" />

    <section class="mx-auto w-full max-w-6xl px-4 py-6 sm:px-8 sm:py-10">
        <header class="mb-8 space-y-2">
            <h1 class="text-3xl font-semibold tracking-tight">Usage</h1>
            <p class="text-sm text-muted-foreground">
                Sample image generation charges in US dollars.
            </p>
        </header>

        <dl class="mb-8 grid gap-4 sm:grid-cols-2">
            <div class="rounded-xl border bg-card p-5 text-card-foreground">
                <dt
                    class="flex items-center gap-2 text-sm font-medium text-muted-foreground"
                >
                    <Wallet class="size-4 text-primary" aria-hidden="true" />
                    Total spent
                </dt>
                <dd
                    class="mt-3 text-2xl font-semibold tracking-tight tabular-nums"
                >
                    $0.046125
                    <span class="text-sm font-medium text-muted-foreground"
                        >USD</span
                    >
                </dd>
            </div>
            <div class="rounded-xl border bg-card p-5 text-card-foreground">
                <dt
                    class="flex items-center gap-2 text-sm font-medium text-muted-foreground"
                >
                    <Image class="size-4 text-primary" aria-hidden="true" />
                    Billed generations
                </dt>
                <dd
                    class="mt-3 text-2xl font-semibold tracking-tight tabular-nums"
                >
                    {{ billedGenerations.length }}
                </dd>
            </div>
        </dl>

        <section
            aria-labelledby="charges-heading"
            class="overflow-hidden rounded-xl border bg-card text-card-foreground"
        >
            <header class="border-b px-5 py-4">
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
                    class="w-full text-left text-sm"
                >
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-medium">
                                Date
                            </th>
                            <th scope="col" class="px-5 py-3 font-medium">
                                Prompt
                            </th>
                            <th
                                scope="col"
                                class="px-5 py-3 text-right font-medium"
                            >
                                Cost (USD)
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="generation in billedGenerations"
                            :key="generation.id"
                        >
                            <td
                                class="px-5 py-4 align-top whitespace-nowrap text-muted-foreground"
                            >
                                {{ generation.date }}
                            </td>
                            <td class="min-w-40 px-5 py-4 align-top">
                                {{ generation.prompt }}
                            </td>
                            <td
                                class="px-5 py-4 text-right align-top font-medium whitespace-nowrap tabular-nums"
                            >
                                {{ generation.actualCost.replace(' USD', '') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </section>
</template>
