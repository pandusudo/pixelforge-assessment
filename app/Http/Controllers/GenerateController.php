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
            'latestGeneration' => function () use ($request, $results) {
                $latest = $results->query($request->user()->id)->latest('generations.id')->first();

                return $latest === null ? null : $results->present($latest);
            },
        ]);
    }
}
