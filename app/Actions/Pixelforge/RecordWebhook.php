<?php

namespace App\Actions\Pixelforge;

use Illuminate\Support\Facades\DB;
use stdClass;

class RecordWebhook
{
    public function __construct(private SyncGeneration $sync) {}

    public function handle(string $eventId, string $eventType, string $payload, ?stdClass $generation): void
    {
        DB::transaction(function () use ($eventId, $eventType, $payload, $generation): void {
            $receivedAt = now();

            $inserted = DB::table('pixelforge_webhook_events')->insertOrIgnore([
                'id' => $eventId,
                'type' => $eventType,
                'payload' => $payload,
                'received_at' => $receivedAt,
            ]);

            if ($inserted === 0 || $generation === null) {
                return;
            }

            $submissionId = $generation->metadata->submission_id ?? null;
            $this->sync->handle($generation, is_string($submissionId) ? $submissionId : null);
        }, attempts: 3);
    }
}
