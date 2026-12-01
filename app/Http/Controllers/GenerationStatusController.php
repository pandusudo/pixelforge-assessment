<?php

namespace App\Http\Controllers;

use App\Services\GenerationResults;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GenerationStatusController
{
    public function __invoke(Request $request, int $generation, GenerationResults $results): JsonResponse
    {
        $result = $results->query($request->user()->id)->findOrFail($generation);

        return response()->json($results->present($result), headers: ['Cache-Control' => 'private, no-store']);
    }
}
