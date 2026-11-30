<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GenerationHistoryController
{
    public function __invoke(Request $request): Response
    {
        $generations = $request->user()->generations()
            ->whereNotNull('generations.pixelforge_id')
            ->leftJoin('pixelforge_generation_states as states', 'states.id', '=', 'generations.pixelforge_id')
            ->select('generations.id', 'generations.prompt', 'generations.created_at', 'states.status')
            ->orderByDesc('generations.id')
            ->get()
            ->map(fn ($generation) => [
                'id' => $generation->id,
                'prompt' => $generation->prompt,
                'date' => $generation->created_at->toDateString(),
                'status' => ucfirst($generation->status ?? 'queued'),
            ]);

        return Inertia::render('History', ['generations' => $generations]);
    }
}
