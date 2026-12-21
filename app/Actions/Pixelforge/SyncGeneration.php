<?php

namespace App\Actions\Pixelforge;

use App\Jobs\ArchiveGenerationImage;
use App\Models\Generation;
use App\Models\User;
use App\Services\PixelforgeGenerationCost;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;
use Throwable;

class SyncGeneration
{
    public const STATUSES = ['queued', 'processing', 'succeeded', 'failed'];

    public function __construct(private PixelforgeGenerationCost $calculator) {}

    /**
     * The caller wraps this in the same transaction as its local submission or event write.
     *
     * @param  array{provider_cost_nanodollars: int, actual_cost_quarter_nanodollars: int}|null  $precomputedCosts
     */
    public function handle(stdClass $snapshot, ?string $submissionId, ?array $precomputedCosts = null): void
    {
        $this->store($snapshot, $submissionId, $precomputedCosts);

        $generation = Generation::query()
            ->join('pixelforge_generation_states as states', 'states.id', '=', 'generations.pixelforge_id')
            ->where('generations.pixelforge_id', $snapshot->id)->where('states.status', 'succeeded')
            ->whereNull('generations.image_archived_at')->value('generations.id');
        if ($generation !== null) {
            DB::afterCommit(static function () use ($generation): void {
                try {
                    ArchiveGenerationImage::dispatch($generation);
                } catch (Throwable $exception) {
                    report($exception);
                }
            });
        }
    }

    /** @param array{provider_cost_nanodollars: int, actual_cost_quarter_nanodollars: int}|null $precomputedCosts */
    private function store(stdClass $snapshot, ?string $submissionId, ?array $precomputedCosts): void
    {
        // Find the owner by provider ID or by a valid local submission UUID.
        $hasSubmissionId = $submissionId !== null && Str::isUuid($submissionId);
        $ownerId = Generation::query()->where('pixelforge_id', $snapshot->id)
            ->when($hasSubmissionId, fn ($query) => $query->orWhere('submission_id', $submissionId))
            ->value('user_id');

        // Use the same user lock as credit reservation before recording a cost update.
        if ($ownerId !== null) {
            User::query()->lockForUpdate()->find($ownerId);
        }

        // Link the provider ID once and clear the pending submission and retry fields.
        if ($hasSubmissionId) {
            Generation::query()
                ->where('submission_id', $submissionId)
                ->whereNull('pixelforge_id')
                ->update(['pixelforge_id' => $snapshot->id, 'retry_at' => null, 'submission_status' => null, 'submission_error' => null]);
        }

        // Calculate final costs when possible and retain the full provider snapshot.
        $costs = $precomputedCosts ?? $this->calculator->calculate($snapshot->status, $snapshot);
        $state = [
            'id' => $snapshot->id,
            'status' => $snapshot->status,
            'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ] + ($costs ?? []);

        // Insert the first snapshot without overwriting an existing provider state.
        $states = DB::table('pixelforge_generation_states');
        $inserted = $states->insertOrIgnore($state);

        // List the stored statuses that this incoming status may advance.
        $allowedPreviousStatuses = match ($snapshot->status) {
            'processing' => ['queued'],
            'succeeded', 'failed' => ['queued', 'processing'],
            default => [],
        };

        // The first snapshot is already saved, and queued cannot advance an existing state.
        if ($inserted !== 0 || $allowedPreviousStatuses === []) {
            return;
        }

        // Lock the state so the transition uses the latest stored status.
        $storedQuery = $states->where('id', $snapshot->id);
        $stored = (clone $storedQuery)->lockForUpdate()->firstOrFail();
        if (in_array($stored->status, $allowedPreviousStatuses, true)) {
            $storedQuery->update($state);

            return;
        }

        if ($stored->status === 'succeeded' && $snapshot->status === 'succeeded'
            && is_string($snapshot->image_url ?? null)
            && ! is_string(json_decode($stored->snapshot)->image_url ?? null)) {
            $storedQuery->update(['snapshot' => $state['snapshot'], 'updated_at' => $state['updated_at']]);
        }

        // A matching terminal status can fill missing costs while preserving recorded amounts.
        if ($stored->status === $snapshot->status && $costs !== null) {
            $storedColumns = (array) $stored;
            $missingCosts = [];
            foreach ($costs as $column => $amount) {
                if (array_key_exists($column, $storedColumns) && $storedColumns[$column] === null) {
                    $missingCosts[$column] = $amount;
                }
            }

            if ($missingCosts !== []) {
                $storedQuery->update($missingCosts + ['snapshot' => $state['snapshot'], 'updated_at' => $state['updated_at']]);
            }
        }
    }
}
