<?php

namespace App\Actions\Pixelforge;

use App\Jobs\CheckPixelforgeGeneration;
use App\Jobs\SendPixelforgeGeneration;
use App\Models\Generation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use stdClass;

class SubmitGeneration
{
    private const MAX_ATTEMPTS = 5;

    private const BACKOFF = [5, 15, 45, 120];

    // Share snapshot synchronization with webhooks and polling.
    public function __construct(private SyncGeneration $sync) {}

    // Send an eligible submission to Pixelforge and handle the outcome.
    public function handle(int $id): void
    {
        $claim = $this->claimAttempt($id);
        if ($claim === null) {
            return;
        }

        [$generation, $previouslyAmbiguous] = $claim;
        $key = config('services.pixelforge.key');
        if (! is_string($key) || trim($key) === '') {
            $this->finish($generation, $previouslyAmbiguous, 'missing_api_key');

            return;
        }

        try {
            $response = Http::acceptJson()->withToken($key)->withoutRedirecting()->timeout(8)
                ->withHeaders(['Idempotency-Key' => $generation->submission_id])
                ->post(rtrim(config('services.pixelforge.base_url'), '/').'/v1/generations', [
                    'prompt' => $generation->prompt,
                    'size' => $generation->size,
                    'quality' => $generation->quality,
                    'reference_images' => $generation->reference_images,
                    'metadata' => ['submission_id' => $generation->submission_id],
                ]);

            if ($this->syncAcceptedResponse($generation, $response)) {
                return;
            }
        } catch (ConnectionException) {
            $this->retry($generation, ambiguous: true, code: 'connection_error');

            return;
        }

        $this->handleUnsuccessfulResponse($generation, $response, $previouslyAmbiguous);
    }

    /**
     * Claim the next due attempt and remember whether a previous attempt was ambiguous.
     *
     * @return array{Generation, bool}|null
     */
    private function claimAttempt(int $id): ?array
    {
        return DB::transaction(function () use ($id) {
            $row = Generation::query()->whereKey($id)->whereNull('pixelforge_id')
                ->where('submission_status', 'sending')->where('retry_at', '<=', now())
                ->lockForUpdate()->first();
            if ($row === null) {
                return null;
            }

            if ($row->submission_attempts >= self::MAX_ATTEMPTS) {
                $this->finish($row, true, 'worker_interrupted');

                return null;
            }

            // Persist uncertainty before touching the network so a crashed worker can be recovered.
            $previouslyAmbiguous = (bool) $row->submission_ambiguous;
            $row->increment('submission_attempts', 1, [
                'submission_ambiguous' => true,
                'retry_at' => now()->addSeconds(30),
            ]);

            return [$row, $previouslyAmbiguous];
        }, attempts: 3);
    }

    // Sync a valid accepted response into the local generation state.
    private function syncAcceptedResponse(Generation $generation, Response $response): bool
    {
        $snapshot = $response->object();
        if (! $response->accepted() || ! $snapshot instanceof stdClass
            || ($snapshot->object ?? null) !== 'generation'
            || ! is_string($snapshot->id ?? null) || ! preg_match('/\Agen_[A-Za-z0-9]{1,60}\z/', $snapshot->id)
            || ! in_array($snapshot->status ?? null, SyncGeneration::STATUSES, true)) {
            return false;
        }

        DB::transaction(fn () => $this->sync->handle($snapshot, $generation->submission_id), attempts: 3);
        if (RefreshGenerationStatus::canCheck($snapshot->id, $snapshot->status, $snapshot->status === 'succeeded')) {
            CheckPixelforgeGeneration::enqueue($generation->id);
        }

        return true;
    }

    // Use the provider error and prior uncertainty to decide whether to retry or finish.
    private function handleUnsuccessfulResponse(Generation $generation, Response $response, bool $previouslyAmbiguous): void
    {
        $code = match ([$response->status(), $response->json('error.code')]) {
            [429, 'rate_limit_exceeded'] => 'rate_limit_exceeded',
            [429, 'concurrency_limit_exceeded'] => 'concurrency_limit_exceeded',
            [503, 'overloaded'] => 'overloaded',
            [429, 'daily_limit_exceeded'] => 'daily_limit_exceeded',
            [400, 'content_policy_violation'] => 'content_policy_violation',
            [422, 'validation_failed'] => 'validation_failed',
            [401, 'invalid_api_key'] => 'invalid_api_key',
            [409, 'idempotency_key_reused'] => 'idempotency_key_reused',
            default => 'unexpected_response',
        };
        $ambiguous = $previouslyAmbiguous || in_array($code, ['unexpected_response', 'idempotency_key_reused'], true);

        if (in_array($code, ['rate_limit_exceeded', 'concurrency_limit_exceeded', 'overloaded', 'unexpected_response'], true)) {
            $this->retry($generation, $ambiguous, $code, max(0, (int) $response->header('Retry-After')));

            return;
        }

        $this->finish($generation, $ambiguous, $code);
    }

    // Retry within the attempt limit, respecting backoff and Retry-After.
    private function retry(Generation $generation, bool $ambiguous, string $code, int $retryAfter = 0): void
    {
        if ($generation->submission_attempts >= self::MAX_ATTEMPTS) {
            $this->finish($generation, $ambiguous, $code);

            return;
        }

        $due = now()->addSeconds(max(self::BACKOFF[$generation->submission_attempts - 1], $retryAfter));
        if ($this->pendingAttempt($generation)->update([
            'retry_at' => $due,
            'submission_ambiguous' => $ambiguous,
            'submission_error' => $code,
        ])) {
            if (config('queue.default') !== 'cloud' || $due->getTimestamp() - now()->getTimestamp() <= 900) {
                SendPixelforgeGeneration::dispatch($generation->id)->delay($due);
            }
        }
    }

    // Keep credits reserved for review, or reject and release the reservation.
    private function finish(Generation $generation, bool $ambiguous, string $code): void
    {
        $updated = $this->pendingAttempt($generation)->update([
            'submission_status' => $ambiguous ? 'review' : 'rejected',
            'submission_ambiguous' => $ambiguous,
            'submission_error' => $code,
            'retry_at' => null,
        ] + ($ambiguous ? [] : ['credit_reservation_quarter_nanodollars' => null]));

        if ($updated && $ambiguous) {
            Log::warning('Pixelforge submission needs review.', ['submission_id' => $generation->submission_id, 'outcome' => $code]);
        }
    }

    /**
     * Match this attempt only while it is current and has no provider ID.
     *
     * @return Builder<Generation>
     */
    private function pendingAttempt(Generation $generation): Builder
    {
        return Generation::query()->whereKey($generation->id)->whereNull('pixelforge_id')
            ->where('submission_status', 'sending')->where('submission_attempts', $generation->submission_attempts);
    }
}
