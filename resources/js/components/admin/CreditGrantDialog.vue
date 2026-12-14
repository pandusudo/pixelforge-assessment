<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref, useId } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatUsd } from '@/lib/formatUsd';
import { store } from '@/routes/admin/users/credit-grants';

const props = defineProps<{
    account: { id: number; name: string; email: string };
    limits: { maxCents: number; dailyMaxCents: number };
}>();

const field = useId();
const open = ref(false);
const processing = ref(false);
const amount = ref('');
const reason = ref('');
const error = ref('');
const pending = ref<{
    request_id: string;
    amount_cents: number;
    reason: string;
}>();

const maxAmount = computed(() => formatUsd(props.limits.maxCents / 100));
const dailyAmount = computed(() => formatUsd(props.limits.dailyMaxCents / 100));

function setOpen(value: boolean) {
    if (processing.value) return;

    open.value = value;
    if (!value && !pending.value) {
        amount.value = '';
        reason.value = '';
        error.value = '';
    }
}

function submit() {
    if (processing.value) return;

    error.value = '';
    if (!pending.value) {
        const input = amount.value.trim();
        const [whole, fraction = ''] = input.split('.');
        const cents = Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
        if (
            !/^\d+(\.\d{1,2})?$/.test(input) ||
            !Number.isSafeInteger(cents) ||
            cents < 1 ||
            cents > props.limits.maxCents
        ) {
            error.value = `Enter an amount from $0.01 to ${maxAmount.value}.`;
            return;
        }

        if (!reason.value.trim()) {
            error.value = 'Enter a reason for the grant.';
            return;
        }

        pending.value = {
            request_id: crypto.randomUUID(),
            amount_cents: cents,
            reason: reason.value.trim(),
        };
    }

    processing.value = true;
    function retryError() {
        error.value =
            'Could not confirm the grant. Retry to check the same request.';
        return false as const;
    }

    router.post(store.url(props.account.id), pending.value, {
        preserveScroll: true,
        onSuccess: () => {
            pending.value = undefined;
            processing.value = false;
            setOpen(false);
        },
        onError: (errors) => {
            pending.value = undefined;
            error.value =
                errors.amount_cents ??
                errors.reason ??
                errors.request_id ??
                'Could not grant credits.';
        },
        onHttpException: retryError,
        onNetworkError: retryError,
        onFinish: () => {
            processing.value = false;
        },
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="setOpen">
        <DialogTrigger as-child>
            <Button class="mt-4" variant="outline" size="sm"
                >Grant credits</Button
            >
        </DialogTrigger>
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Grant credits</DialogTitle>
                <DialogDescription class="wrap-anywhere">
                    Add compensation credit to {{ account.name }} ({{
                        account.email
                    }}).
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-5" novalidate @submit.prevent="submit">
                <fieldset :disabled="!!pending" class="space-y-4">
                    <div class="space-y-1.5">
                        <Label :for="`${field}-amount`">Amount (USD)</Label>
                        <Input
                            :id="`${field}-amount`"
                            v-model="amount"
                            inputmode="decimal"
                            placeholder="0.00"
                            maxlength="18"
                            :aria-describedby="`${field}-limits`"
                            required
                        />
                        <p
                            :id="`${field}-limits`"
                            class="text-sm text-muted-foreground"
                        >
                            Up to {{ maxAmount }} per grant and
                            {{ dailyAmount }} per admin per UTC day.
                        </p>
                    </div>
                    <div class="space-y-1.5">
                        <Label :for="`${field}-reason`">Reason</Label>
                        <textarea
                            :id="`${field}-reason`"
                            v-model="reason"
                            rows="3"
                            maxlength="250"
                            required
                            class="w-full rounded-lg border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50"
                        />
                    </div>
                </fieldset>

                <InputError role="alert" :message="error" />

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="processing"
                        @click="setOpen(false)"
                        >Cancel</Button
                    >
                    <Button type="submit" :disabled="processing">
                        {{
                            processing
                                ? 'Recording grant…'
                                : pending
                                  ? 'Retry grant'
                                  : 'Confirm grant'
                        }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
