<?php

namespace App\Http\Controllers;

use App\Actions\Pixelforge\RecordWebhook;
use Illuminate\Http\Request;
use JsonException;
use Symfony\Component\HttpFoundation\Response;

class PixelforgeWebhookController
{
    private const GENERATION_STATUSES = [
        'generation.processing' => 'processing',
        'generation.succeeded' => 'succeeded',
        'generation.failed' => 'failed',
    ];

    public function __invoke(Request $request, RecordWebhook $recordWebhook): Response
    {
        $payload = $request->getContent();

        try {
            $event = json_decode($payload, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->invalidPayload();
        }

        $id = $event->id ?? null;
        $type = $event->type ?? null;

        // Check the event ID prefix and event type format.
        if (! is_string($id) || ! preg_match('/\Aevt_[A-Za-z0-9]{1,60}\z/', $id)
            || ! is_string($type) || ! preg_match('/\A[a-z][a-z0-9_.]{0,99}\z/', $type)) {
            return $this->invalidPayload();
        }

        $generation = null;
        $expectedStatus = self::GENERATION_STATUSES[$type] ?? null;

        // Only supported generation events need a generation snapshot.
        if ($expectedStatus !== null) {
            $generation = $event->data->object ?? null;
            $generationId = $generation->id ?? null;

            // Check the generation ID, object type, and status expected for this event.
            if (! is_string($generationId) || ! preg_match('/\Agen_[A-Za-z0-9]{1,60}\z/', $generationId)
                || ($generation->object ?? null) !== 'generation'
                || ($generation->status ?? null) !== $expectedStatus) {
                return $this->invalidPayload();
            }
        }

        $recordWebhook->handle($id, $type, $payload, $generation);

        return response()->noContent();
    }

    private function invalidPayload(): Response
    {
        return response()->json(['message' => 'Invalid Pixelforge event.'], 400);
    }
}
