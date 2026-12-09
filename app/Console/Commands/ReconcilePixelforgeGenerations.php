<?php

namespace App\Console\Commands;

use App\Actions\Pixelforge\SyncGeneration;
use App\Services\PixelforgeGenerationCost;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use stdClass;

class ReconcilePixelforgeGenerations extends Command
{
    protected $signature = 'pixelforge:reconcile';

    protected $description = 'Refresh stale active generations from Pixelforge';

    public function handle(SyncGeneration $sync, PixelforgeGenerationCost $calculator): int
    {
        $lock = Cache::lock('pixelforge:reconcile:lock', 120);
        if (! $lock->get()) {
            return self::SUCCESS;
        }

        try {
            $this->refreshDue($sync, $calculator);
        } finally {
            $lock->release();
        }

        return self::SUCCESS;
    }

    private function refreshDue(SyncGeneration $sync, PixelforgeGenerationCost $calculator): void
    {
        if (Cache::has('pixelforge:reconcile:cooldown')) {
            return;
        }

        $due = DB::table('generations as g')
            ->leftJoin('pixelforge_generation_states as s', 's.id', '=', 'g.pixelforge_id')
            ->whereNotNull('g.pixelforge_id')
            ->where(fn ($q) => $q->whereNull('s.id')->orWhereIn('s.status', ['queued', 'processing']))
            ->whereRaw('COALESCE(s.updated_at, g.created_at) <= ?', [now()->subMinute()])
            ->where(fn ($q) => $q->whereNull('g.next_status_check_at')->orWhere('g.next_status_check_at', '<=', now()))
            ->orderByRaw('COALESCE(g.next_status_check_at, g.created_at)')
            ->orderBy('g.id')
            ->limit(6)
            ->get(['g.id', 'g.pixelforge_id', 'g.status_check_failures']);

        foreach ($due as $generation) {
            $id = $generation->pixelforge_id;
            $url = rtrim(config('services.pixelforge.base_url'), '/').'/v1/generations/'.rawurlencode($id);
            try {
                $response = Http::acceptJson()->withToken((string) config('services.pixelforge.key'))
                    ->withoutRedirecting()->timeout(8)->get($url);
            } catch (ConnectionException) {
                $this->defer($generation, 'connection error');

                continue;
            }

            $snapshot = $response->object();
            if (! $response->ok() || ! $snapshot instanceof stdClass || ($snapshot->id ?? null) !== $id
                || ($snapshot->object ?? null) !== 'generation'
                || ! in_array($snapshot->status ?? null, SyncGeneration::STATUSES, true)
                || ($snapshot->status === 'succeeded' && $calculator->calculate('succeeded', $snapshot) === null)) {
                $delay = $this->defer($generation, 'HTTP '.$response->status(), (int) $response->header('Retry-After'));
                if (in_array($response->status(), [401, 403, 429], true)) {
                    Cache::put('pixelforge:reconcile:cooldown', true, $delay);

                    break;
                }

                continue;
            }

            DB::transaction(function () use ($sync, $snapshot, $generation) {
                $sync->handle($snapshot, null);
                DB::table('generations')->where('id', $generation->id)->update([
                    'status_check_failures' => 0,
                    'next_status_check_at' => now()->addMinute(),
                ]);
            }, attempts: 3);
        }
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
            'generation' => $generation->pixelforge_id, 'reason' => $reason,
            'attempt' => $failures, 'retry_after' => $delay,
        ]);

        return $delay;
    }
}
