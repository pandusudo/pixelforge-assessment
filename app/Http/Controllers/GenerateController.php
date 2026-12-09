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
            'pricing' => fn () => $pricing->cached(),
            'generations' => function () use ($request, $results) {
                $query = $results->query($request->user()->id);
                $terminalStatuses = ['succeeded', 'failed'];
                $recent = (clone $query)->select('generations.id')
                    ->whereIn('states.status', $terminalStatuses)
                    ->orderByDesc('states.updated_at')->latest('generations.id')->limit(5);

                return $query->where(fn ($visible) => $visible
                    ->whereNull('states.status')
                    ->orWhereNotIn('states.status', $terminalStatuses)
                    ->orWhereIn('generations.id', $recent))
                    ->latest('generations.id')->get()->map($results->present(...));
            },
        ]);
    }
}
