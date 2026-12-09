<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

const page = usePage();
</script>

<template>
    <span
        class="flex size-9 shrink-0 items-center justify-center rounded-xl border border-primary/30 bg-accent text-primary"
    >
        <AppLogoIcon class="size-6" />
    </span>
    <span
        class="truncate text-base leading-tight font-semibold tracking-tight"
        >{{ page.props.name }}</span
    >
</template>
