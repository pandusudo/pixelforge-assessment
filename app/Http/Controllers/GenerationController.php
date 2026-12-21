<?php

namespace App\Http\Controllers;

use App\Jobs\SendPixelforgeGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Services\GenerationCredits;
use App\Services\GenerationResults;
use App\Services\GettingStarted;
use App\Services\PixelforgePricing;
use App\Services\PromptModeration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class GenerationController
{
    public function __construct(
        private PromptModeration $moderation,
        private PixelforgePricing $pricing,
        private GenerationResults $results,
        private GenerationCredits $credits,
    ) {}

    // Render the signed-in user's generation history.
    public function index(Request $request): Response
    {
        $statuses = ['Sending', 'Review', 'Queued', 'Processing', 'Succeeded', 'Failed'];
        $status = $request->query('status');
        $status = in_array($status, $statuses, true) ? $status : null;
        $query = $this->results->query($request->user()->id);

        if ($status !== null) {
            $query->where(fn ($filter) => $filter->where('states.status', strtolower($status))
                ->orWhere(fn ($local) => $local->whereNull('states.status')->where(function ($submission) use ($status): void {
                    match ($status) {
                        'Sending', 'Review' => $submission->where('generations.submission_status', strtolower($status)),
                        'Queued' => $submission->whereNull('generations.submission_status'),
                        'Failed' => $submission->where('generations.submission_status', 'rejected'),
                        default => $submission->whereRaw('1 = 0'),
                    };
                })));
        }

        return Inertia::render('History', [
            'recordOnboardingVisit' => $request->user()->onboarding_step !== null
                && $request->user()->onboarding_history_at === null,
            'status' => $status,
            'generations' => fn () => $query->latest('generations.id')->paginate(25)
                ->appends($status === null ? [] : ['status' => $status])->through($this->results->present(...)),
        ]);
    }

    // Render the generation form with pricing and recent results.
    public function create(Request $request): Response
    {
        $results = $this->results;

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
            'pricing' => fn () => $this->pricing->cached(),
            'generations' => function () use ($request, $results) {
                $currentId = filter_var($request->header('X-Current-Generation'), FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);

                return $results->workspaceQuery($request->user()->id, $currentId === false ? null : $currentId)
                    ->get()->map($results->present(...));
            },
        ]);
    }

    // Validate the submit payload and acquire a lock for its submission ID.
    public function store(Request $request): JsonResponse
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

        $response = Cache::lock('pixelforge:submit:'.$submissionId, 30)->get(fn () => $this->checkSubmissionBeforeQueueing(
            $request->user(),
            $submissionId,
            $payload,
            $validated['estimate'] ?? null,
        ));

        if ($response === false) {
            return response()->json(['message' => 'This submission is still in progress. Try again shortly.'], 429, ['Retry-After' => '2']);
        }

        return $response;
    }

    // Return the status and result of a generation owned by the user.
    public function show(Request $request, int $generation): JsonResponse
    {
        $result = $this->results->query($request->user()->id)->findOrFail($generation);

        return response()->json($this->results->present($result), headers: ['Cache-Control' => 'private, no-store']);
    }

    /**
     * Reuse an existing submission or check pricing and moderation before queueing it.
     *
     * @param  array{prompt: string, size: string, quality: string, reference_images: list<string>}  $payload
     * @param  array{minimum: int|string, maximum: int|string}|null  $submittedEstimate
     */
    private function checkSubmissionBeforeQueueing(User $user, string $submissionId, array $payload, ?array $submittedEstimate): JsonResponse
    {
        $generation = Generation::query()->where('submission_id', $submissionId)->first();
        if ($generation !== null) {
            if ($generation->user_id !== $user->id || $generation->only(array_keys($payload)) !== $payload) {
                return response()->json(['message' => 'This submission ID is already in use.'], 409);
            }

            if ($generation->pixelforge_id !== null || $generation->submission_status !== null) {
                return $this->acceptedSubmissionResponse($generation);
            }
        }

        $latestPricing = $this->pricing->refresh();
        if ($latestPricing === null) {
            return response()->json(['message' => 'Pricing is unavailable. Try again shortly.'], 503);
        }

        $estimate = $this->pricing->estimate(
            $latestPricing,
            $payload['prompt'],
            $payload['size'],
            $payload['quality'],
            count($payload['reference_images']),
        );

        if ($submittedEstimate === null
            || (int) $submittedEstimate['minimum'] !== $estimate['minimum']
            || (int) $submittedEstimate['maximum'] !== $estimate['maximum']) {
            return response()->json(['pricing' => $latestPricing, 'estimate' => $estimate], 409);
        }

        $moderation = $this->moderation->allows($payload['prompt']);

        return match ($moderation) {
            true => $this->reserveCreditsAndQueueGeneration($user, $generation, $submissionId, $payload, $estimate),
            false => throw ValidationException::withMessages([
                'prompt' => 'This prompt violates the content policy. Edit it and try again.',
            ]),
            null => response()->json(['message' => 'Prompt moderation is unavailable. Try again shortly.'], 503),
        };
    }

    /**
     * Reserve credits and save the generation in a transaction, then dispatch the job.
     *
     * @param  array{prompt: string, size: string, quality: string, reference_images: list<string>}  $payload
     * @param  array{minimum: int, maximum: int}  $estimate
     */
    private function reserveCreditsAndQueueGeneration(User $user, ?Generation $generation, string $submissionId, array $payload, array $estimate): JsonResponse
    {
        $reservation = $estimate['maximum'] * GenerationCredits::UNITS_PER_MICRODOLLAR;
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

        return $this->acceptedSubmissionResponse($outcome);
    }

    private function acceptedSubmissionResponse(Generation $generation): JsonResponse
    {
        $result = $this->results->query($generation->user_id)->findOrFail($generation->id);

        return response()->json([
            'id' => $generation->id,
            'history_url' => route('history', absolute: false),
            'generation' => $this->results->present($result),
        ], 202);
    }
}
