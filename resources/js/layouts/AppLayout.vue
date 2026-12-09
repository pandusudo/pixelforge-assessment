<script setup lang="ts">
import AppHeader from '@/components/AppHeader.vue';
import { Toaster } from '@/components/ui/sonner';
</script>

<template>
    <div
        class="min-h-dvh lg:grid lg:grid-cols-[13rem_minmax(0,1fr)] lg:grid-rows-[auto_minmax(0,1fr)]"
    >
        <a
            href="#main-content"
            class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-md focus:bg-card focus:p-3"
            >Skip to content</a
        >
        <AppHeader />
        <main
            id="main-content"
            tabindex="-1"
            class="min-w-0 lg:col-start-2 lg:row-start-2"
        >
            <slot />
        </main>
    </div>
    <Toaster />
</template>
