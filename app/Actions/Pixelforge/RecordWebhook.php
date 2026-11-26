<?php

namespace App\Actions\Pixelforge;

use Illuminate\Support\Facades\DB;
use stdClass;

class RecordWebhook
{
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

            // Key by the provider ID so an event can arrive before the create response.
            $state = [
                'id' => $generation->id,
                'status' => $generation->status,
                'snapshot' => json_encode($generation, JSON_THROW_ON_ERROR),
                'updated_at' => $receivedAt,
            ];

            $inserted = DB::table('pixelforge_generation_states')->insertOrIgnore($state);

            if ($inserted === 0 && $generation->status !== 'processing') {
                // The condition is evaluated by the database even for concurrent deliveries.
                DB::table('pixelforge_generation_states')
                    ->where('id', $generation->id)
                    ->where('status', 'processing')
                    ->update($state);
            }
        }, attempts: 3);
    }
}
