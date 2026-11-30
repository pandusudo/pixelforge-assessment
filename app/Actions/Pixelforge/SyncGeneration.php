<?php

namespace App\Actions\Pixelforge;

use App\Models\Generation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

class SyncGeneration
{
    public const STATUSES = ['queued', 'processing', 'succeeded', 'failed'];

    // The caller wraps this in the same transaction as its local submission or event write.
    public function handle(stdClass $snapshot, ?string $submissionId): void
    {
        if ($submissionId !== null && Str::isUuid($submissionId)) {
            Generation::query()
                ->where('submission_id', $submissionId)
                ->whereNull('pixelforge_id')
                ->update(['pixelforge_id' => $snapshot->id, 'retry_at' => null]);
        }

        $state = [
            'id' => $snapshot->id,
            'status' => $snapshot->status,
            'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ];

        $inserted = DB::table('pixelforge_generation_states')->insertOrIgnore($state);
        $earlierStatuses = match ($snapshot->status) {
            'processing' => ['queued'],
            'succeeded', 'failed' => ['queued', 'processing'],
            default => [],
        };

        if ($inserted === 0 && $earlierStatuses !== []) {
            DB::table('pixelforge_generation_states')
                ->where('id', $snapshot->id)
                ->whereIn('status', $earlierStatuses)
                ->update($state);
        }
    }
}
