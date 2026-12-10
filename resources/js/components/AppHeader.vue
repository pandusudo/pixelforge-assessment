<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ChartNoAxesColumn,
    History,
    Menu,
    Settings,
    Sparkles,
    Wallet,
} from '@lucide/vue';
import { ref } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sheet,
    SheetContent,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useCreditBalance } from '@/composables/useCreditBalance';
import { formatUsd } from '@/lib/formatUsd';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useInitials } from '@/composables/useInitials';
import { generate, history, usage, home } from '@/routes';
import { edit as editProfile } from '@/routes/profile';

const page = usePage();
const { getInitials } = useInitials();
const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
const creditBalance = useCreditBalance();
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
        class="sticky top-0 col-start-1 row-span-2 row-start-1 hidden h-dvh self-start overflow-y-auto border-r bg-card px-3 py-3 lg:block"
    >
        <Link :href="home()" class="flex items-center gap-2.5 rounded-md px-2">
            <AppLogo />
        </Link>
        <nav class="mt-6 grid gap-1" aria-label="Workspace">
            <Link
                v-for="item in links"
                :key="item.label"
                :data-onboarding-target="
                    item.label === 'History' ? 'history' : undefined
                "
                :href="item.href"
                :aria-current="isActive(item) ? 'page' : undefined"
                class="studio-nav-link flex items-center gap-2.5"
            >
                <component
                    :is="item.icon"
                    class="size-4 shrink-0"
                    aria-hidden="true"
                />
                {{ item.label }}
            </Link>
        </nav>
    </aside>

    <header class="border-b bg-background lg:col-start-2 lg:row-start-1">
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
                <SheetContent side="left" class="w-72 p-6">
                    <SheetTitle>Navigation</SheetTitle>
                    <nav class="grid gap-1" aria-label="Workspace">
                        <Link
                            v-for="item in links"
                            :key="item.label"
                            :href="item.href"
                            :aria-current="isActive(item) ? 'page' : undefined"
                            class="studio-nav-link flex items-center gap-2.5"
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
                </SheetContent>
            </Sheet>
            <Link
                :href="home()"
                class="flex min-w-0 items-center gap-2.5 rounded-md lg:hidden"
            >
                <AppLogo />
            </Link>
            <div class="ml-auto flex shrink-0 items-center gap-2 sm:gap-3">
                <Link
                    v-if="creditBalance"
                    data-onboarding-target="balance"
                    :href="usage()"
                    :aria-label="`Credit balance: ${formatUsd(creditBalance.available)}. View Usage.`"
                    class="flex min-h-9 items-center gap-1.5 rounded-full border bg-card px-2.5 text-xs font-medium tabular-nums hover:bg-accent"
                >
                    <Wallet
                        class="hidden size-4 text-primary sm:block"
                        aria-hidden="true"
                    />
                    {{ formatUsd(creditBalance.available) }}
                </Link>
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button
                            variant="outline"
                            size="icon"
                            class="rounded-full bg-card text-xs text-primary"
                            aria-label="Account menu"
                            data-test="sidebar-menu-button"
                        >
                            {{ getInitials(page.props.auth.user.name) }}
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-56">
                        <UserMenuContent :user="page.props.auth.user" />
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </div>
    </header>
</template>
