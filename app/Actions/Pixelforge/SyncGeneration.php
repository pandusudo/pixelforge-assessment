<?php

namespace App\Actions\Pixelforge;

use App\Models\Generation;
use App\Models\User;
use App\Services\PixelforgeGenerationCost;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

class SyncGeneration
{
    public const STATUSES = ['queued', 'processing', 'succeeded', 'failed'];

    public function __construct(private PixelforgeGenerationCost $calculator) {}

    // The caller wraps this in the same transaction as its local submission or event write.
    public function handle(stdClass $snapshot, ?string $submissionId): void
    {
        $hasSubmissionId = $submissionId !== null && Str::isUuid($submissionId);
        $ownerId = Generation::query()->where('pixelforge_id', $snapshot->id)
            ->when($hasSubmissionId, fn ($query) => $query->orWhere('submission_id', $submissionId))
            ->value('user_id');

        if ($ownerId !== null) {
            User::query()->lockForUpdate()->find($ownerId);
        }

        if ($hasSubmissionId) {
            Generation::query()
                ->where('submission_id', $submissionId)
                ->whereNull('pixelforge_id')
                ->update(['pixelforge_id' => $snapshot->id, 'retry_at' => null, 'submission_status' => null, 'submission_error' => null]);
        }

        $costs = $this->calculator->calculate($snapshot->status, $snapshot);
        $state = [
            'id' => $snapshot->id,
            'status' => $snapshot->status,
            'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ] + ($costs ?? []);

        $states = DB::table('pixelforge_generation_states');
        $inserted = $states->insertOrIgnore($state);
        $earlierStatuses = match ($snapshot->status) {
            'processing' => ['queued'],
            'succeeded', 'failed' => ['queued', 'processing'],
            default => [],
        };

        if ($inserted !== 0 || $earlierStatuses === []) {
            return;
        }

        $storedQuery = $states->where('id', $snapshot->id);
        $stored = (clone $storedQuery)->lockForUpdate()->firstOrFail();
        if (in_array($stored->status, $earlierStatuses, true)) {
            $storedQuery->update($state);

            return;
        }

        if ($stored->status === $snapshot->status && $costs !== null) {
            $missingCosts = array_intersect_key($costs, array_filter((array) $stored, fn ($value) => $value === null));
            if ($missingCosts !== []) {
                $storedQuery->update($missingCosts + ['snapshot' => $state['snapshot'], 'updated_at' => $state['updated_at']]);
            }
        }
    }
}
