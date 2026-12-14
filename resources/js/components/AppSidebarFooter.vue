<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronUp, ListChecks, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useCreditBalance } from '@/composables/useCreditBalance';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useInitials } from '@/composables/useInitials';
import { formatUsd } from '@/lib/formatUsd';
import { gettingStarted, usage } from '@/routes';

const props = defineProps<{ mobile?: boolean; hideBalance?: boolean }>();
const emit = defineEmits<{ navigate: [] }>();
const page = usePage();
const balance = useCreditBalance();
const visibleBalance = computed(() =>
    props.hideBalance ? null : balance.value,
);
const { getInitials } = useInitials();
const { isCurrentUrl } = useCurrentUrl();
const menuHost = ref<HTMLElement>();
</script>

<template>
    <footer class="grid shrink-0 gap-2 pt-4">
        <Button
            v-if="page.props.gettingStartedOpen"
            as-child
            variant="ghost"
            class="group w-full justify-start border border-primary/70 bg-transparent text-primary hover:border-primary hover:bg-transparent hover:text-primary hover:shadow-sm dark:hover:bg-transparent"
        >
            <Link
                :href="gettingStarted()"
                :aria-current="
                    isCurrentUrl(gettingStarted()) ? 'page' : undefined
                "
                @click="emit('navigate')"
            >
                <ListChecks
                    aria-hidden="true"
                    class="motion-safe:transition-transform motion-safe:duration-150 motion-safe:group-hover:translate-x-0.5"
                />
                Getting Started
            </Link>
        </Button>
        <div
            class="flex min-h-12 items-stretch divide-x divide-border rounded-xl border border-border bg-card"
        >
            <DropdownMenu :modal="!mobile">
                <DropdownMenuTrigger as-child>
                    <button
                        type="button"
                        class="flex items-center px-2 hover:bg-accent focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring motion-safe:transition-colors motion-safe:duration-150"
                        :class="
                            visibleBalance
                                ? 'shrink-0 gap-1 rounded-l-xl'
                                : 'w-full min-w-0 gap-2 rounded-xl'
                        "
                        :aria-label="`Account menu for ${page.props.auth.user.name}`"
                        data-test="sidebar-menu-button"
                    >
                        <Avatar class="size-7 shrink-0 rounded-lg">
                            <AvatarImage
                                v-if="page.props.auth.user.avatar"
                                :src="page.props.auth.user.avatar"
                                alt=""
                            />
                            <AvatarFallback
                                class="rounded-lg bg-accent text-xs font-medium text-primary"
                            >
                                {{ getInitials(page.props.auth.user.name) }}
                            </AvatarFallback>
                        </Avatar>
                        <span
                            v-if="!visibleBalance"
                            class="min-w-0 flex-1 truncate text-left text-sm font-medium"
                        >
                            Account
                        </span>
                        <ChevronUp
                            class="size-3 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    side="top"
                    align="start"
                    class="w-56"
                    :portal-target="mobile ? menuHost : undefined"
                >
                    <UserMenuContent
                        :user="page.props.auth.user"
                        @navigate="emit('navigate')"
                    />
                </DropdownMenuContent>
            </DropdownMenu>
            <Link
                v-if="visibleBalance"
                :href="usage()"
                :aria-label="`Credit balance: ${formatUsd(visibleBalance.available)}. View Usage.`"
                class="flex min-w-0 flex-1 items-center gap-1.5 rounded-r-xl px-2 py-1.5 hover:bg-accent focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring motion-safe:transition-colors motion-safe:duration-150"
                @click="emit('navigate')"
            >
                <Wallet
                    class="size-3.5 shrink-0 text-primary"
                    aria-hidden="true"
                />
                <span class="min-w-0 leading-tight">
                    <span class="block text-[0.6875rem] text-muted-foreground"
                        >Credit balance</span
                    >
                    <span
                        class="block text-sm font-semibold wrap-anywhere text-primary tabular-nums"
                        >{{ formatUsd(visibleBalance.available) }}</span
                    >
                </span>
            </Link>
        </div>
        <div v-if="mobile" ref="menuHost" class="contents" />
    </footer>
</template>
