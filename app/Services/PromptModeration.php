<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class PromptModeration
{
    public function allows(string $prompt): ?bool
    {
        $key = config('services.openai.key');

        if (! is_string($key) || trim($key) === '') {
            return null;
        }

        try {
            $response = Http::withToken($key)->acceptJson()->timeout(5)
                ->post('https://api.openai.com/v1/moderations', [
                    'model' => config('services.openai.moderation_model'),
                    'input' => $prompt,
                ]);
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $blocked = false;

        foreach (config('services.openai.blocked_categories') as $category) {
            $result = $response->json("results.0.categories.{$category}");

            if (! is_bool($result)) {
                return null;
            }

            $blocked = $blocked || $result;
        }

        return ! $blocked;
    }
}
