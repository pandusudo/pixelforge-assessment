<?php

namespace App\Http\Controllers;

use App\Services\GenerationResults;
use App\Services\GettingStarted;
use App\Services\PixelforgePricing;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GenerateController
{
    public function __invoke(Request $request, PixelforgePricing $pricing, GenerationResults $results): Response
    {
        return Inertia::render('Generate', [
            'showGenerationGuide' => fn () => $request->query('guide') === 'first-generation'
                && (app(GettingStarted::class)->tasks($request->user())['generation'] ?? null) === 'pending',
            'onboardingStep' => $request->user()->onboarding_step,
            'onboardingCredit' => fn () => $request->user()->onboarding_step === 0
                ? $results->actualCostUsd((int) $request->user()->getAttribute('credit_grant_quarter_nanodollars'))
                : null,
            'onboardingChecklist' => function () use ($request, $results): ?array {
                $user = $request->user();

                return $user->onboarding_step === null ? null : [
                    'generation' => $results->hasSucceeded($user->id),
                    'usage' => $user->onboarding_usage_at !== null,
                    'history' => $user->onboarding_history_at !== null,
                ];
            },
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
