<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import { home } from '@/routes';

withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        split?: boolean;
        compact?: boolean;
    }>(),
    { split: true },
);
</script>

<template>
    <div class="min-h-dvh" :class="{ 'lg:grid lg:grid-cols-2': split }">
        <div
            class="flex min-h-dvh min-w-0 flex-col"
            :class="
                compact
                    ? 'px-4 py-4 sm:px-8 sm:py-5'
                    : 'px-5 py-6 sm:px-10 sm:py-8'
            "
        >
            <header>
                <Link
                    :href="home()"
                    class="inline-flex items-center gap-2.5 rounded-md"
                >
                    <AppLogo />
                </Link>
            </header>
            <main
                class="mx-auto flex w-full grow flex-col justify-center"
                :class="compact ? 'max-w-sm py-4' : 'max-w-md py-12'"
            >
                <div
                    v-if="title || description"
                    :class="compact ? 'mb-4 space-y-2' : 'mb-7 space-y-3'"
                >
                    <h1
                        v-if="title"
                        :class="
                            compact
                                ? 'text-3xl leading-tight font-semibold tracking-tight sm:text-4xl'
                                : 'studio-title'
                        "
                    >
                        {{ title }}
                    </h1>
                    <p
                        v-if="description"
                        class="text-base text-muted-foreground"
                    >
                        {{ description }}
                    </p>
                </div>
                <div
                    class="studio-panel"
                    :class="compact ? 'p-4 sm:p-5' : 'p-5 sm:p-7'"
                >
                    <slot />
                </div>
            </main>
        </div>
        <div
            v-if="split"
            class="studio-artwork relative m-3 hidden overflow-hidden rounded-[1.75rem] lg:block"
            :class="{ 'min-h-[36rem]': !compact }"
            aria-hidden="true"
        >
            <img
                src="/brand/violet-ribbon.webp"
                alt=""
                class="absolute inset-0 size-full object-cover object-center"
            />
        </div>
    </div>
</template>
