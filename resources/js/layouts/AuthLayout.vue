<script setup lang="ts">
import AuthLayout from '@/layouts/auth/AuthSplitLayout.vue';

const { title = '', description = '', split = true } = defineProps<{
    title?: string;
    description?: string;
    split?: boolean;
}>();
</script>

<template>
    <AuthLayout :title="title" :description="description" :split="split">
        <slot />
    </AuthLayout>
</template>
