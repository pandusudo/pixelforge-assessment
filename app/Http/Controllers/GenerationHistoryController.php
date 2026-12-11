<?php

namespace App\Http\Controllers;

use App\Services\GenerationResults;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GenerationHistoryController
{
    public function __invoke(Request $request, GenerationResults $results): Response
    {
        return Inertia::render('History', [
            'recordOnboardingVisit' => $request->user()->onboarding_step !== null
                && $request->user()->onboarding_history_at === null,
            'generations' => fn () => $results->query($request->user()->id)
                ->latest('generations.id')->get()->map($results->present(...)),
        ]);
    }
}
