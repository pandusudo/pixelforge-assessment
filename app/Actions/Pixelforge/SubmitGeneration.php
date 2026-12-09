<?php

namespace App\Actions\Pixelforge;

use App\Models\Generation;
use App\Services\GenerationResults;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use stdClass;

class SubmitGeneration
{
    public function __construct(private SyncGeneration $sync, private GenerationResults $results) {}

    public function handle(Generation $generation): JsonResponse
    {
        if ($generation->pixelforge_id !== null) {
            return $this->accepted($generation);
        }

        $key = config('services.pixelforge.key');
        if (! is_string($key) || trim($key) === '') {
            Generation::query()->whereKey($generation->id)->whereNull('pixelforge_id')->update([
                'credit_reservation_quarter_nanodollars' => null,
                'retry_at' => now(),
            ]);

            return response()->json(['message' => 'Image generation is unavailable. Try again shortly.'], 503);
        }

        $submissionId = $generation->submission_id;
        try {
            $response = Http::acceptJson()->withToken($key)->timeout(8)
                ->withHeaders(['Idempotency-Key' => $submissionId])
                ->post(rtrim(config('services.pixelforge.base_url'), '/').'/v1/generations', [
                    'prompt' => $generation->prompt,
                    'size' => $generation->size,
                    'quality' => $generation->quality,
                    'reference_images' => $generation->reference_images,
                    'metadata' => ['submission_id' => $submissionId],
                ]);
        } catch (ConnectionException) {
            return $this->uncertain($generation);
        }

        $snapshot = $response->object();
        if ($response->accepted() && $snapshot instanceof stdClass
            && ($snapshot->object ?? null) === 'generation'
            && is_string($snapshot->id ?? null) && preg_match('/\Agen_[A-Za-z0-9]{1,60}\z/', $snapshot->id)
            && in_array($snapshot->status ?? null, SyncGeneration::STATUSES, true)) {
            DB::transaction(fn () => $this->sync->handle($snapshot, $submissionId), attempts: 3);

            return $this->accepted($generation);
        }

        $generation->refresh();
        if ($generation->pixelforge_id !== null) {
            return $this->accepted($generation);
        }

        return $this->rejected($generation, $response);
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

    private function uncertain(Generation $generation): JsonResponse
    {
        if ($generation->refresh()->pixelforge_id !== null) {
            return $this->accepted($generation);
        }

        return response()->json([
            'code' => 'submission_unconfirmed',
            'message' => 'We could not confirm your submission. Retry to check the same request.',
        ], 503);
    }

    private function rejected(Generation $generation, Response $response): JsonResponse
    {
        $code = $response->json('error.code');
        [$status, $message, $defaultDelay] = match ($code) {
            'rate_limit_exceeded' => [429, 'Pixelforge is receiving too many requests. Try again shortly.', 5],
            'concurrency_limit_exceeded' => [429, 'Pixelforge is already processing the maximum number of images. Try again shortly.', 5],
            'daily_limit_exceeded' => [429, 'Pixelforge’s daily generation limit has been reached. Try again after midnight UTC.', null],
            'overloaded' => [503, 'Pixelforge is temporarily overloaded. Try again shortly.', 2],
            'content_policy_violation' => [422, 'Pixelforge rejected this prompt. Edit it and try again.', null],
            'validation_failed' => [422, 'Pixelforge rejected the generation settings. Check your inputs and try again.', null],
            'invalid_api_key' => [503, 'Image generation is unavailable. Try again shortly.', null],
            'idempotency_key_reused' => [409, 'Pixelforge could not reuse this submission ID.', null],
            default => [null, '', null],
        };

        if ($status === null) {
            return $this->uncertain($generation);
        }

        $retryAfter = $defaultDelay === null ? null : max(
            1,
            ctype_digit($response->header('Retry-After')) ? (int) $response->header('Retry-After') : $defaultDelay,
        );
        Generation::query()->whereKey($generation->id)->whereNull('pixelforge_id')->update([
            'credit_reservation_quarter_nanodollars' => null,
            'retry_at' => now()->addSeconds($retryAfter ?? 0),
        ]);

        return response()->json(['message' => $message], $status, $retryAfter === null ? [] : ['Retry-After' => (string) $retryAfter]);
    }
}
