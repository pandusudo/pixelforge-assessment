<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import DashboardPage from '@/components/DashboardPage.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';

const sections = [
    { title: 'Profile', href: editProfile() },
    { title: 'Security', href: editSecurity() },
    { title: 'Appearance', href: editAppearance() },
];
const { isCurrentOrParentUrl } = useCurrentUrl();
</script>

<template>
    <DashboardPage title="Settings">
        <nav class="flex flex-wrap gap-1 border-b pb-3" aria-label="Settings">
            <Link
                v-for="section in sections"
                :key="section.title"
                :href="section.href"
                :aria-current="
                    isCurrentOrParentUrl(section.href) ? 'page' : undefined
                "
                class="studio-nav-link"
                >{{ section.title }}</Link
            >
        </nav>

        <div class="grid max-w-3xl min-w-0 gap-3">
            <slot />
        </div>
    </DashboardPage>
</template>
