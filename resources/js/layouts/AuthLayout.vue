<script setup lang="ts">
import AuthSplitLayout from '@/layouts/auth/AuthSplitLayout.vue';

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
    <AuthSplitLayout v-bind="$props">
        <slot />
    </AuthSplitLayout>
</template>
