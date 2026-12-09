<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { CreditCard } from '@lucide/vue';
import { computed, ref } from 'vue';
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

const presets = ['5', '10', '25'];
const demoCard = '4242 4242 4242 4242';
const demoExpiry = '12/34';
const demoCvc = '123';

const open = ref(false);
const processing = ref(false);
const pending = ref<{ purchase_id: string; amount_cents: number }>();
const amount = ref('10');
const name = ref('');
const card = ref('');
const expiry = ref('');
const cvc = ref('');
const error = ref('');

const cents = computed(() => {
    const input = amount.value.trim();
    if (!/^\d{1,3}(\.\d{1,2})?$/.test(input)) {
        return null;
    }

    const [whole, fraction = ''] = input.split('.');
    const value = Number(whole) * 100 + Number(fraction.padEnd(2, '0'));

    return value >= 100 && value <= 50000 ? value : null;
});

const total = computed(() =>
    cents.value === null ? '—' : `$${(cents.value / 100).toFixed(2)}`,
);

function fillDemoCard() {
    name.value = 'Demo Customer';
    card.value = demoCard;
    expiry.value = demoExpiry;
    cvc.value = demoCvc;
}

function setOpen(value: boolean) {
    if (processing.value) {
        return;
    }

    open.value = value;
    if (!value) {
        name.value = card.value = expiry.value = cvc.value = '';
    }
}

function submit() {
    if (processing.value) {
        return;
    }

    error.value = '';
    if (!pending.value) {
        if (cents.value === null) {
            error.value = 'Enter an amount from $1.00 to $500.00.';
            return;
        }
        if (
            !name.value.trim() ||
            card.value.replace(/\s/g, '') !== demoCard.replace(/\s/g, '') ||
            expiry.value !== demoExpiry ||
            cvc.value !== demoCvc
        ) {
            error.value =
                'Enter the demo card details or select Use demo card.';
            return;
        }

        pending.value = {
            purchase_id: crypto.randomUUID(),
            amount_cents: cents.value,
        };
    }

    processing.value = true;
    function retryError() {
        error.value =
            'Could not confirm the top-up. Retry to check the same purchase.';
        return false as const;
    }

    router.post('/usage/top-ups', pending.value, {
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
                errors.purchase_id ??
                'Could not complete the top-up.';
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
            <Button size="sm">Buy credits</Button>
        </DialogTrigger>
        <DialogContent
            class="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-xl"
        >
            <DialogHeader>
                <DialogTitle>Credit checkout</DialogTitle>
                <DialogDescription
                    >Choose an amount in USD to add to your
                    balance.</DialogDescription
                >
            </DialogHeader>
            <form
                class="space-y-5"
                novalidate
                autocomplete="off"
                @submit.prevent="submit"
            >
                <fieldset :disabled="!!pending" class="space-y-3">
                    <legend class="mb-2 text-sm font-semibold">
                        Top-up amount
                    </legend>
                    <div class="grid grid-cols-3 gap-2">
                        <Button
                            v-for="preset in presets"
                            :key="preset"
                            type="button"
                            :variant="amount === preset ? 'default' : 'outline'"
                            :aria-pressed="amount === preset"
                            @click="amount = preset"
                            >${{ preset }}</Button
                        >
                    </div>
                    <label class="block space-y-1 text-sm">
                        <span>Custom amount (USD)</span>
                        <Input
                            v-model="amount"
                            inputmode="decimal"
                            maxlength="6"
                            placeholder="0.00"
                        />
                        <span class="block text-xs text-muted-foreground"
                            >$1.00–$500.00</span
                        >
                    </label>
                </fieldset>
                <fieldset :disabled="!!pending" class="space-y-3 border-t pt-3">
                    <legend class="pr-2 text-sm font-semibold">
                        Payment details
                    </legend>
                    <div
                        class="flex items-center justify-between gap-2 text-sm"
                    >
                        <span class="flex items-center gap-2"
                            ><CreditCard class="size-4" aria-hidden="true" />
                            Credit card</span
                        >
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="fillDemoCard"
                            >Use demo card</Button
                        >
                    </div>
                    <label class="block space-y-1 text-sm">
                        <span>Name on card</span>
                        <Input
                            v-model="name"
                            placeholder="Demo Customer"
                            maxlength="60"
                        />
                    </label>
                    <label class="block space-y-1 text-sm">
                        <span>Card number</span>
                        <Input
                            v-model="card"
                            inputmode="numeric"
                            :placeholder="demoCard"
                            maxlength="19"
                        />
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="space-y-1 text-sm">
                            <span>Expiry</span>
                            <Input
                                v-model="expiry"
                                :placeholder="demoExpiry"
                                maxlength="5"
                            />
                        </label>
                        <label class="space-y-1 text-sm">
                            <span>CVC</span>
                            <Input
                                v-model="cvc"
                                inputmode="numeric"
                                :placeholder="demoCvc"
                                maxlength="3"
                            />
                        </label>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Test mode · Use the demo card. No charge will be made.
                    </p>
                </fieldset>
                <dl class="space-y-2 rounded-md border bg-muted/40 p-3 text-sm">
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">Credit purchase</dt>
                        <dd class="tabular-nums">{{ total }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted-foreground">Fees</dt>
                        <dd class="tabular-nums">$0.00</dd>
                    </div>
                    <div
                        class="flex justify-between gap-3 border-t pt-2 font-semibold"
                    >
                        <dt>Total (USD)</dt>
                        <dd class="tabular-nums">{{ total }}</dd>
                    </div>
                </dl>
                <p
                    v-if="error"
                    role="alert"
                    class="text-sm text-destructive-foreground"
                >
                    {{ error }}
                </p>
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
                                ? 'Processing…'
                                : pending
                                  ? 'Retry purchase'
                                  : cents === null
                                    ? 'Confirm purchase'
                                    : `Pay ${total}`
                        }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
