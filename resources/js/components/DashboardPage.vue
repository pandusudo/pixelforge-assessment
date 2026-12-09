<script setup lang="ts">
defineProps<{ title: string }>();
</script>

<template>
    <div class="studio-page space-y-4">
        <header
            class="flex min-h-8 flex-wrap items-center justify-between gap-3"
        >
            <h1 class="dashboard-title flex min-h-8 min-w-0 items-center">
                {{ title }}
            </h1>
            <slot name="actions" />
        </header>
        <slot />
    </div>
</template>
