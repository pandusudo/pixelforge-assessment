<?php

namespace App\Services\Admin;

use App\Models\User;
use App\Services\GenerationCredits;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreditGrants
{
    /** @return array{maxCents: int, dailyMaxCents: int} */
    public function limits(): array
    {
        return [
            'maxCents' => Config::integer('credits.admin_grants.max_cents'),
            'dailyMaxCents' => Config::integer('credits.admin_grants.daily_max_cents'),
        ];
    }

    public function grant(User $admin, User $recipient, string $requestId, int $cents, string $reason): void
    {
        $requestId = strtolower($requestId);
        $reason = trim($reason);
        DB::transaction(function () use ($admin, $recipient, $requestId, $cents, $reason): void {
            // Lock the operator for the daily limit and the recipient for balance changes.
            $accounts = User::query()->whereKey([$admin->id, $recipient->id])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $operator = $accounts->get($admin->id);
            abort_unless($operator?->can('access-admin') && $operator->hasVerifiedEmail(), 403);
            abort_unless($accounts->has($recipient->id), 404);

            $amount = $cents * GenerationCredits::UNITS_PER_CENT;
            $ledger = DB::table('admin_credit_grants');
            $request = (clone $ledger)->where('request_id', $requestId);
            $recorded = $request->first();

            if ($recorded === null) {
                $now = now('UTC')->toImmutable();
                $today = $now->startOfDay();
                $this->validateLimits($admin->id, $cents, $today);

                if ($ledger->insertOrIgnore([
                    'request_id' => $requestId,
                    'admin_user_id' => $admin->id,
                    'recipient_user_id' => $recipient->id,
                    'amount_quarter_nanodollars' => $amount,
                    'reason' => $reason,
                    'created_at' => $now,
                ]) === 1) {
                    return;
                }

                $recorded = $request->firstOrFail();
            }

            if ((int) $recorded->admin_user_id !== $admin->id || (int) $recorded->recipient_user_id !== $recipient->id
                || (int) $recorded->amount_quarter_nanodollars !== $amount || $recorded->reason !== $reason) {
                throw ValidationException::withMessages(['request_id' => __('This grant has already been recorded with different details.')]);
            }
        }, attempts: 3);
    }

    private function validateLimits(int $adminId, int $cents, CarbonImmutable $today): void
    {
        $limits = $this->limits();
        if ($cents > $limits['maxCents']) {
            throw ValidationException::withMessages(['amount_cents' => __('The amount exceeds the per-grant limit.')]);
        }

        $used = (int) DB::table('admin_credit_grants')->where('admin_user_id', $adminId)
            ->where('created_at', '>=', $today)->where('created_at', '<', $today->addDay())
            ->sum('amount_quarter_nanodollars');

        if ($cents > $limits['dailyMaxCents'] - intdiv($used, GenerationCredits::UNITS_PER_CENT)) {
            throw ValidationException::withMessages(['amount_cents' => __('The amount exceeds your remaining daily grant limit.')]);
        }
    }
}
