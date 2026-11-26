<?php

namespace App\Http\Controllers;

use App\Services\PromptModeration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class PromptModerationController
{
    public function __invoke(Request $request, PromptModeration $moderation): Response
    {
        $prompt = $request->input('prompt');
        $validated = Validator::make(
            ['prompt' => is_string($prompt) ? trim($prompt) : $prompt],
            ['prompt' => ['required', 'string', 'max:2000']],
        )->validate();

        return match ($moderation->allows($validated['prompt'])) {
            true => response()->noContent(),
            false => throw ValidationException::withMessages([
                'prompt' => 'This prompt violates the content policy. Edit it and try again.',
            ]),
            null => response()->json(['message' => 'Prompt moderation is unavailable. Try again shortly.'], 503),
        };
    }
}
