<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ChartNoAxesColumn,
    History,
    Menu,
    Settings,
    Sparkles,
} from '@lucide/vue';
import { ref } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import AppSidebarFooter from '@/components/AppSidebarFooter.vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { generate, history, usage, home } from '@/routes';
import { edit as editProfile } from '@/routes/profile';

const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
const menuOpen = ref(false);
const links = [
    { label: 'Generate', href: generate(), icon: Sparkles },
    { label: 'History', href: history(), icon: History },
    { label: 'Usage', href: usage(), icon: ChartNoAxesColumn },
    {
        label: 'Settings',
        href: editProfile(),
        icon: Settings,
        section: '/settings/',
    },
];

function isActive(item: (typeof links)[number]) {
    return item.section
        ? isCurrentOrParentUrl(item.section)
        : isCurrentUrl(item.href);
}
</script>

<template>
    <aside
        class="sticky top-0 col-start-1 row-start-1 hidden h-dvh flex-col self-start overflow-hidden border-r bg-card px-3 py-3 lg:flex"
    >
        <Link :href="home()" class="flex items-center gap-2.5 rounded-md px-2">
            <AppLogo />
        </Link>
        <nav
            class="mt-6 grid min-h-0 flex-1 content-start gap-1 overflow-y-auto"
            aria-label="Workspace"
        >
            <Link
                v-for="item in links"
                :key="item.label"
                :data-onboarding-target="
                    item.label === 'History' ? 'history' : undefined
                "
                :href="item.href"
                :aria-current="isActive(item) ? 'page' : undefined"
                class="studio-nav-link flex items-center gap-2.5 motion-safe:transition-colors motion-safe:duration-150 motion-safe:ease-out"
            >
                <component
                    :is="item.icon"
                    class="size-4 shrink-0"
                    aria-hidden="true"
                />
                {{ item.label }}
            </Link>
        </nav>
        <AppSidebarFooter />
    </aside>

    <header class="border-b bg-background lg:hidden">
        <div
            class="studio-container flex min-h-14 items-center gap-2 py-2 sm:gap-4"
        >
            <Sheet v-model:open="menuOpen">
                <SheetTrigger as-child>
                    <Button
                        variant="ghost"
                        size="icon"
                        class="lg:hidden"
                        aria-label="Open navigation"
                        data-onboarding-target="menu"
                    >
                        <Menu />
                    </Button>
                </SheetTrigger>
                <SheetContent
                    side="left"
                    class="flex w-72 max-w-full flex-col overflow-hidden p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))]"
                >
                    <SheetTitle>Navigation</SheetTitle>
                    <nav
                        class="grid min-h-0 flex-1 content-start gap-1 overflow-y-auto"
                        aria-label="Workspace"
                    >
                        <Link
                            v-for="item in links"
                            :key="item.label"
                            :href="item.href"
                            :aria-current="isActive(item) ? 'page' : undefined"
                            class="studio-nav-link flex items-center gap-2.5 motion-safe:transition-colors motion-safe:duration-150 motion-safe:ease-out"
                            @click="menuOpen = false"
                        >
                            <component
                                :is="item.icon"
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {{ item.label }}
                        </Link>
                    </nav>
                    <AppSidebarFooter mobile @navigate="menuOpen = false" />
                </SheetContent>
            </Sheet>
            <Link
                :href="home()"
                class="flex min-w-0 items-center gap-2.5 rounded-md lg:hidden"
            >
                <AppLogo />
            </Link>
        </div>
    </header>
</template>
