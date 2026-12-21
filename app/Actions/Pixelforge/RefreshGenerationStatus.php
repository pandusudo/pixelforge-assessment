<?php

namespace App\Actions\Pixelforge;

use App\Services\PixelforgeGenerationCost;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use stdClass;

class RefreshGenerationStatus
{
    private const LOCK = 'pixelforge:reconcile:lock';

    private const COOLDOWN = 'pixelforge:reconcile:cooldown';

    private const ACTIVE_STATUSES = ['queued', 'processing'];

    public function __construct(private SyncGeneration $sync, private PixelforgeGenerationCost $calculator) {}

    public static function canCheck(?string $providerId, ?string $providerStatus, bool $missingCost): bool
    {
        return $providerId !== null && ($providerStatus === null
            || in_array($providerStatus, self::ACTIVE_STATUSES, true)
            || ($providerStatus === 'succeeded' && $missingCost));
    }

    public function check(int $generationId): GenerationStatusCheck
    {
        return Cache::lock(self::LOCK, 120)->get(function () use ($generationId): GenerationStatusCheck {
            $generation = $this->generations()->where('g.id', $generationId)->first([
                'g.id', 'g.pixelforge_id', 'g.status_check_failures', 'g.next_status_check_at',
                's.status', 's.provider_cost_nanodollars', 's.actual_cost_quarter_nanodollars',
            ]);

            if ($generation === null) {
                return GenerationStatusCheck::Ineligible;
            }

            $missingCost = $generation->provider_cost_nanodollars === null
                || $generation->actual_cost_quarter_nanodollars === null;
            if (! self::canCheck($generation->pixelforge_id, $generation->status, $missingCost)) {
                return GenerationStatusCheck::Ineligible;
            }

            if (Cache::has(self::COOLDOWN)) {
                return GenerationStatusCheck::CoolingDown;
            }

            if ($generation->next_status_check_at !== null && now()->lt($generation->next_status_check_at)) {
                return GenerationStatusCheck::Deferred;
            }

            return $this->refresh($generation);
        }) ?: GenerationStatusCheck::Deferred;
    }

    public function checkDue(): void
    {
        Cache::lock(self::LOCK, 120)->get(function (): void {
            if (Cache::has(self::COOLDOWN)) {
                return;
            }

            $due = $this->generations()
                ->where(fn (Builder $query) => $query
                    ->whereNull('s.id')
                    ->orWhereIn('s.status', self::ACTIVE_STATUSES)
                    ->orWhere(fn (Builder $query) => $query->where('s.status', 'succeeded')
                        ->where(fn (Builder $query) => $query
                            ->whereNull('s.provider_cost_nanodollars')
                            ->orWhereNull('s.actual_cost_quarter_nanodollars'))))
                ->whereRaw('COALESCE(s.updated_at, g.created_at) <= ?', [now()->subMinute()])
                ->where(fn (Builder $query) => $query->whereNull('g.next_status_check_at')->orWhere('g.next_status_check_at', '<=', now()))
                ->orderByRaw('COALESCE(g.next_status_check_at, g.created_at)')
                ->orderBy('g.id')->limit(6)
                ->get(['g.id', 'g.pixelforge_id', 'g.status_check_failures']);

            foreach ($due as $generation) {
                if ($this->refresh($generation) === GenerationStatusCheck::CoolingDown) {
                    break;
                }
            }
        });
    }

    private function generations(): Builder
    {
        return DB::table('generations as g')
            ->leftJoin('pixelforge_generation_states as s', 's.id', '=', 'g.pixelforge_id')
            ->whereNotNull('g.pixelforge_id');
    }

    private function refresh(stdClass $generation): GenerationStatusCheck
    {
        $id = $generation->pixelforge_id;
        $url = rtrim(config('services.pixelforge.base_url'), '/').'/v1/generations/'.rawurlencode($id);
        try {
            $response = Http::acceptJson()->withToken((string) config('services.pixelforge.key'))
                ->withoutRedirecting()->timeout(8)->get($url);
        } catch (ConnectionException) {
            $this->defer($generation, 'connection error');

            return GenerationStatusCheck::Deferred;
        }

        $snapshot = $response->object();
        if (! $response->ok() || ! $snapshot instanceof stdClass || ($snapshot->id ?? null) !== $id
            || ($snapshot->object ?? null) !== 'generation'
            || ! in_array($snapshot->status ?? null, SyncGeneration::STATUSES, true)) {
            return $this->deferResponse($generation, $response);
        }

        $costs = null;
        if ($snapshot->status === 'succeeded') {
            $costs = $this->calculator->calculate('succeeded', $snapshot);
            if ($costs === null) {
                // Preserve a usable image even if the provider has yet to supply billing data.
                if (is_string($snapshot->image_url ?? null)) {
                    DB::transaction(fn () => $this->sync->handle($snapshot, null), attempts: 3);
                }

                return $this->deferResponse($generation, $response);
            }
        }

        DB::transaction(function () use ($snapshot, $generation, $costs): void {
            $this->sync->handle($snapshot, null, precomputedCosts: $costs);
            DB::table('generations')->where('id', $generation->id)->update([
                'status_check_failures' => 0,
                'next_status_check_at' => now()->addMinute(),
            ]);
        }, attempts: 3);

        return GenerationStatusCheck::Checked;
    }

    private function deferResponse(stdClass $generation, Response $response): GenerationStatusCheck
    {
        $delay = $this->defer($generation, 'HTTP '.$response->status(), (int) $response->header('Retry-After'));
        if (in_array($response->status(), [401, 403, 429], true)) {
            Cache::put(self::COOLDOWN, true, $delay);

            return GenerationStatusCheck::CoolingDown;
        }

        return GenerationStatusCheck::Deferred;
    }

    private function defer(stdClass $generation, string $reason, int $retryAfter = 0): int
    {
        $failures = $generation->status_check_failures + 1;
        $delay = max($retryAfter, 60 * (2 ** min($failures - 1, 5)));
        DB::table('generations')->where('id', $generation->id)->update([
            'next_status_check_at' => now()->addSeconds($delay),
            'status_check_failures' => $failures,
        ]);
        Log::warning('Pixelforge generation status check deferred.', [
            'generation' => $generation->pixelforge_id, 'reason' => $reason, 'attempt' => $failures, 'retry_after' => $delay,
        ]);

        return $delay;
    }
}
