<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\GenerationCredits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CreditTopUpController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'purchase_id' => ['required', 'uuid'],
            'amount_cents' => ['required', 'integer', 'between:100,50000'],
        ]);
        $userId = $request->user()->id;

        $amount = (int) $validated['amount_cents'];
        $units = $amount * GenerationCredits::UNITS_PER_CENT;

        DB::transaction(function () use ($userId, $validated, $units): void {
            User::query()->lockForUpdate()->findOrFail($userId);

            $purchase = [
                'user_id' => $userId,
                'purchase_id' => strtolower($validated['purchase_id']),
            ];
            $recorded = DB::table('credit_top_ups')->where($purchase)->value('amount_quarter_nanodollars');

            if ($recorded === null) {
                DB::table('credit_top_ups')->insert($purchase + [
                    'amount_quarter_nanodollars' => $units,
                    'created_at' => now(),
                ]);
            } elseif ((int) $recorded !== $units) {
                throw ValidationException::withMessages([
                    'amount_cents' => 'This checkout was already completed with a different amount.',
                ]);
            }
        }, attempts: 3);

        $formatted = sprintf('%d.%02d', intdiv($amount, 100), $amount % 100);
        Inertia::flash('toast', ['type' => 'success', 'message' => '$'.$formatted.' added to your credit balance.']);

        return to_route('usage', status: 303);
    }
}
