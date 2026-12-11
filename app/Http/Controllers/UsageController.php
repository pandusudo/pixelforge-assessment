<?php

namespace App\Http\Controllers;

use App\Models\Generation;
use App\Services\GenerationResults;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UsageController
{
    public function __invoke(Request $request, GenerationResults $results): Response
    {
        $charges = $results->query($request->user()->id)
            ->select('generations.id', 'generations.prompt', 'generations.created_at', 'states.actual_cost_quarter_nanodollars')
            ->where('states.status', 'succeeded')
            ->whereNotNull('states.actual_cost_quarter_nanodollars')
            ->latest('generations.id')
            ->get();

        return Inertia::render('Usage', [
            'recordOnboardingVisit' => $request->user()->onboarding_step !== null
                && $request->user()->onboarding_usage_at === null,
            'totalSpent' => $results->actualCostUsd($charges->sum('actual_cost_quarter_nanodollars')),
            'billedCount' => $charges->count(),
            'charges' => $charges->map(fn (Generation $generation) => [
                'id' => $generation->id,
                'date' => $generation->created_at->toDateString(),
                'prompt' => $generation->prompt,
                'actualCost' => $results->actualCostUsd($generation->getAttribute('actual_cost_quarter_nanodollars')),
            ]),
        ]);
    }
}
