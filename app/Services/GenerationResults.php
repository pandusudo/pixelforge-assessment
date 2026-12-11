<?php

namespace App\Services;

use App\Models\Generation;
use Illuminate\Database\Eloquent\Builder;

class GenerationResults
{
    public function hasSucceeded(int $userId): bool
    {
        return $this->query($userId)->where('states.status', 'succeeded')->exists();
    }

    /** @return Builder<Generation> */
    public function query(int $userId): Builder
    {
        return $this->snapshotQuery()->where('generations.user_id', $userId);
    }

    /** @return Builder<Generation> */
    public function snapshotQuery(): Builder
    {
        return Generation::query()
            ->where(fn ($query) => $query->whereNotNull('generations.pixelforge_id')->orWhereNotNull('generations.submission_status'))
            ->leftJoin('pixelforge_generation_states as states', 'states.id', '=', 'generations.pixelforge_id')
            ->select(
                'generations.id', 'generations.user_id', 'generations.pixelforge_id',
                'generations.prompt', 'generations.created_at', 'generations.image_archived_at',
                'generations.estimate_minimum_microdollars', 'generations.estimate_maximum_microdollars',
                'generations.submission_status', 'generations.submission_error', 'states.status', 'states.snapshot', 'states.actual_cost_quarter_nanodollars',
            )
            ->withCasts(['actual_cost_quarter_nanodollars' => 'integer']);
    }

    /** @return array<string, mixed> */
    public function present(Generation $generation): array
    {
        $status = $generation->getAttribute('status') ?? match ($generation->submission_status) {
            'sending' => 'sending',
            'review' => 'review',
            'rejected' => 'failed',
            default => 'queued',
        };
        $storedSnapshot = $generation->getAttribute('snapshot');
        $snapshot = is_string($storedSnapshot) ? json_decode($storedSnapshot) : null;
        $minimum = $generation->estimate_minimum_microdollars;
        $maximum = $generation->estimate_maximum_microdollars;
        $actual = $generation->getAttribute('actual_cost_quarter_nanodollars');

        return [
            'id' => $generation->id,
            'prompt' => $generation->prompt,
            'date' => $generation->created_at->toDateString(),
            'status' => ucfirst($status),
            'delayed' => in_array($status, ['queued', 'processing'], true)
                && $generation->created_at->lte(now()->subMinutes(2)),
            'imageUrl' => $status === 'succeeded' && $generation->image_archived_at !== null
                ? route('generations.image', $generation->id, absolute: false)
                : $this->providerImageUrl($generation),
            'errorMessage' => $status === 'failed' ? match ($snapshot->error->code ?? $generation->submission_error) {
                'content_policy_violation' => 'Pixelforge rejected this prompt. Edit it and try again.',
                'validation_failed' => 'Pixelforge rejected the generation settings.',
                'overloaded', 'rate_limit_exceeded', 'concurrency_limit_exceeded' => 'Pixelforge is busy. Try again shortly.',
                'daily_limit_exceeded' => 'Pixelforge’s daily limit has been reached. Try again after midnight UTC.',
                'missing_api_key', 'invalid_api_key' => 'Image generation is unavailable.',
                'generation_failed' => 'Pixelforge could not generate an image from this prompt.',
                'internal_error' => 'Pixelforge encountered a temporary error. You can try again.',
                default => 'Image generation failed. You can try again.',
            } : null,
            'estimate' => $minimum !== null && $maximum !== null ? [
                'minimum' => $this->decimalUsd($minimum, 1000000, 6),
                'maximum' => $this->decimalUsd($maximum, 1000000, 6),
            ] : null,
            'actualCost' => match (true) {
                $status === 'failed' => '0.00',
                $status === 'succeeded' && $actual !== null => $this->actualCostUsd($actual),
                default => null,
            },
        ];
    }

    public function providerImageUrl(Generation $generation): ?string
    {
        if ($generation->getAttribute('status') !== 'succeeded') {
            return null;
        }

        $raw = $generation->getAttribute('snapshot');
        $snapshot = is_string($raw) ? json_decode($raw) : null;

        return $this->imageUrl($snapshot->image_url ?? null, $snapshot->image_url_expires_at ?? null);
    }

    private function imageUrl(mixed $url, mixed $expiresAt): ?string
    {
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)
            || ! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            return null;
        }

        $expiry = is_string($expiresAt) ? strtotime($expiresAt) : false;

        return $expiry !== false && $expiry <= now()->getTimestamp() ? null : $url;
    }

    public function actualCostUsd(int $amount): string
    {
        return $this->decimalUsd($amount, 4000000000, 11);
    }

    private function decimalUsd(int $amount, int $unitsPerDollar, int $places): string
    {
        $fraction = ($amount % $unitsPerDollar) * intdiv(10 ** $places, $unitsPerDollar);
        $digits = rtrim(str_pad((string) $fraction, $places, '0', STR_PAD_LEFT), '0');

        return intdiv($amount, $unitsPerDollar).'.'.str_pad($digits, 2, '0');
    }
}
