<?php

namespace App\Http\Controllers;

use App\Models\Generation;
use App\Models\User;
use App\Services\GenerationCredits;
use App\Services\GenerationResults;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UsageController
{
    public function index(Request $request, GenerationResults $results): Response
    {
        $query = $results->query($request->user()->id)
            ->select('generations.id', 'generations.prompt', 'generations.created_at', 'states.actual_cost_quarter_nanodollars')
            ->where('states.status', 'succeeded')
            ->whereNotNull('states.actual_cost_quarter_nanodollars');
        $totals = (clone $query)->toBase()->select([])
            ->selectRaw('COUNT(*) AS billed, COALESCE(SUM(states.actual_cost_quarter_nanodollars), 0) AS spent')->first();

        return Inertia::render('Usage', [
            'recordOnboardingVisit' => $request->user()->onboarding_step !== null
                && $request->user()->onboarding_usage_at === null,
            'totalSpent' => $results->actualCostUsd((int) $totals->spent),
            'billedCount' => (int) $totals->billed,
            'charges' => $query->latest('generations.id')->paginate(25)->through(fn (Generation $generation) => [
                'id' => $generation->id,
                'date' => $generation->created_at->toDateString(),
                'prompt' => $generation->prompt,
                'actualCost' => $results->actualCostUsd($generation->getAttribute('actual_cost_quarter_nanodollars')),
            ]),
        ]);
    }

    public function storeTopUp(Request $request): RedirectResponse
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
