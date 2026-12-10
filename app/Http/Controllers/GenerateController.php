<?php

namespace App\Http\Controllers;

use App\Services\GenerationResults;
use App\Services\PixelforgePricing;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GenerateController
{
    public function __invoke(Request $request, PixelforgePricing $pricing, GenerationResults $results): Response
    {
        return Inertia::render('Generate', [
            'onboardingStep' => $request->user()->onboarding_step,
            'pricing' => fn () => $pricing->cached(),
            'generations' => function () use ($request, $results) {
                $query = $results->query($request->user()->id);
                $terminalStatuses = ['succeeded', 'failed'];
                // The current generation occupies one slot while the workspace shows three others.
                $recent = (clone $query)->select('generations.id')->latest('generations.id')->limit(4);
                $currentId = filter_var($request->header('X-Current-Generation'), FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);

                return $query->where(function ($visible) use ($terminalStatuses, $recent, $currentId) {
                    $visible->whereNull('states.status')
                        ->orWhereNotIn('states.status', $terminalStatuses)
                        ->orWhereIn('generations.id', $recent);

                    if ($currentId !== false) {
                        $visible->orWhere('generations.id', $currentId);
                    }
                })
                    ->latest('generations.id')->get()->map($results->present(...));
            },
        ]);
    }
}
