<?php

namespace App\Http\Controllers;

use App\Jobs\SendPixelforgeGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Services\GenerationCredits;
use App\Services\GenerationResults;
use App\Services\PixelforgePricing;
use App\Services\PromptModeration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SubmitGenerationController
{
    public function __construct(
        private PromptModeration $moderation,
        private PixelforgePricing $pricing,
        private GenerationResults $results,
        private GenerationCredits $credits,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $prompt = $request->input('prompt');
        $validated = Validator::make(
            array_replace($request->all(), ['prompt' => is_string($prompt) ? trim($prompt) : $prompt]),
            [
                'prompt' => ['required', 'string', 'max:2000'],
                'submission_id' => ['required', 'uuid'],
                'size' => ['required', Rule::in(PixelforgePricing::SIZES)],
                'quality' => ['required', Rule::in(PixelforgePricing::QUALITIES)],
                'reference_images' => ['sometimes', 'array', 'list', 'max:4'],
                'reference_images.*' => ['required', 'string', 'url:http,https'],
                'estimate' => ['nullable', 'array:minimum,maximum', 'required_array_keys:minimum,maximum'],
                'estimate.minimum' => ['required_with:estimate', 'integer', 'min:0'],
                'estimate.maximum' => ['required_with:estimate', 'integer', 'gte:estimate.minimum'],
            ],
        )->validate();

        $submissionId = strtolower($validated['submission_id']);
        $payload = [
            'prompt' => $validated['prompt'],
            'size' => $validated['size'],
            'quality' => $validated['quality'],
            'reference_images' => $validated['reference_images'] ?? [],
        ];

        return Cache::lock('pixelforge:submit:'.$submissionId, 30)->get(fn () => $this->submitRequest(
            $request->user(),
            $submissionId,
            $payload,
            $validated['estimate'] ?? null,
        )) ?: response()->json(['message' => 'This submission is still in progress. Try again shortly.'], 429, ['Retry-After' => '2']);
    }

    /**
     * @param  array{prompt: string, size: string, quality: string, reference_images: list<string>}  $payload
     * @param  array{minimum: int|string, maximum: int|string}|null  $shown
     */
    private function submitRequest(User $user, string $submissionId, array $payload, ?array $shown): JsonResponse
    {
        $generation = Generation::query()->where('submission_id', $submissionId)->first();
        if ($generation !== null) {
            if ($generation->user_id !== $user->id || $generation->only(array_keys($payload)) !== $payload) {
                return response()->json(['message' => 'This submission ID is already in use.'], 409);
            }

            if ($generation->pixelforge_id !== null || $generation->submission_status !== null) {
                return $this->accepted($generation);
            }
        }

        $latest = $this->pricing->refresh();
        if ($latest === null) {
            return response()->json(['message' => 'Pricing is unavailable. Try again shortly.'], 503);
        }

        $estimate = $this->pricing->estimate(
            $latest,
            $payload['prompt'],
            $payload['size'],
            $payload['quality'],
            count($payload['reference_images']),
        );

        if ($shown === null || (int) $shown['minimum'] !== $estimate['minimum'] || (int) $shown['maximum'] !== $estimate['maximum']) {
            return response()->json(['pricing' => $latest, 'estimate' => $estimate], 409);
        }

        $moderation = $this->moderation->allows($payload['prompt']);

        return match ($moderation) {
            true => $this->storeAndSubmit($user, $generation, $submissionId, $payload, $estimate),
            false => throw ValidationException::withMessages([
                'prompt' => 'This prompt violates the content policy. Edit it and try again.',
            ]),
            null => response()->json(['message' => 'Prompt moderation is unavailable. Try again shortly.'], 503),
        };
    }

    /**
     * @param  array{prompt: string, size: string, quality: string, reference_images: list<string>}  $payload
     * @param  array{minimum: int, maximum: int}  $estimate
     */
    private function storeAndSubmit(User $user, ?Generation $generation, string $submissionId, array $payload, array $estimate): JsonResponse
    {
        $reservation = $estimate['maximum'] * 4000;
        $outcome = DB::transaction(function () use ($user, $generation, $submissionId, $payload, $estimate, $reservation) {
            $account = User::query()->lockForUpdate()->findOrFail($user->id);
            $generation?->refresh();

            if ($generation?->pixelforge_id !== null) {
                return $generation;
            }

            $balance = $this->credits->amounts($account);
            if ($balance['available'] < $reservation) {
                return response()->json([
                    'code' => 'insufficient_credit',
                    'message' => 'Your credit balance is too low for this estimate.',
                    'creditBalance' => $this->credits->present($balance),
                ], 422);
            }

            $approved = [
                'estimate_minimum_microdollars' => $estimate['minimum'],
                'estimate_maximum_microdollars' => $estimate['maximum'],
                'credit_reservation_quarter_nanodollars' => $reservation,
                'submission_status' => 'sending',
                'retry_at' => now(),
            ];

            if ($generation === null) {
                return $account->generations()->create($payload + $approved + ['submission_id' => $submissionId]);
            }

            Generation::query()->whereKey($generation->id)->whereNull('pixelforge_id')->update($approved);

            return $generation->refresh();
        }, attempts: 3);

        if (! $outcome instanceof Generation) {
            return $outcome;
        }

        if ($outcome->pixelforge_id === null) {
            try {
                SendPixelforgeGeneration::dispatch($outcome->id);
            } catch (Throwable $exception) {
                // The scheduler can recover the durable submission if enqueueing fails.
                report($exception);
            }
        }

        return $this->accepted($outcome);
    }

    private function accepted(Generation $generation): JsonResponse
    {
        $result = $this->results->query($generation->user_id)->findOrFail($generation->id);

        return response()->json([
            'id' => $generation->id,
            'history_url' => route('history', absolute: false),
            'generation' => $this->results->present($result),
        ], 202);
    }
}
