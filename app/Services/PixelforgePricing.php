<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

class PixelforgePricing
{
    public const SIZES = ['1024x1024', '1536x1024', '1024x1536'];

    public const QUALITIES = ['low', 'medium', 'high'];

    private const TOKEN_TYPES = ['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'];

    /**
     * @return array<string, mixed>|null
     */
    public function cached(): ?array
    {
        return Cache::get($this->cacheKey()) ?? $this->refresh();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function refresh(): ?array
    {
        try {
            $response = Http::acceptJson()->timeout(3)->get($this->url());
        } catch (ConnectionException) {
            return null;
        }

        $payload = $response->json();

        if (! $response->successful() || ! is_array($payload)) {
            return null;
        }

        $rules = [
            'currency' => 'required|in:usd',
            'unit' => 'required|in:per_1m_tokens',
            'tokens.characters_per_text_token' => 'required|integer:strict|between:1,1000000',
            'tokens.text_token_variance' => 'required|numeric|between:0,1',
            'tokens.per_reference_image' => 'required|integer:strict|between:0,1000000',
        ];

        foreach (self::TOKEN_TYPES as $type) {
            // USD per million tokens maps to integer nanodollars per token.
            $rules["rates.$type"] = ['required', 'string', 'regex:/\A[0-9]{1,4}(?:\.[0-9]{1,3})?\z/'];
        }

        foreach (self::QUALITIES as $quality) {
            $rules["tokens.reasoning.$quality.min"] = "required|integer:strict|between:0,1000000|lte:tokens.reasoning.$quality.max";
            $rules["tokens.reasoning.$quality.max"] = 'required|integer:strict|between:0,1000000';

            foreach (self::SIZES as $size) {
                $rules["tokens.output.$quality.$size"] = 'required|integer:strict|between:0,1000000';
            }
        }

        $validator = Validator::make($payload, $rules);
        if ($validator->fails()) {
            return null;
        }

        $validated = $validator->validated();
        $tokens = $validated['tokens'];
        $rates = [];
        foreach (self::TOKEN_TYPES as $type) {
            [$whole, $fraction] = array_pad(explode('.', $validated['rates'][$type], 2), 2, '');
            $rates[$type] = (int) $whole * 1000 + (int) str_pad($fraction, 3, '0');
        }

        $pricing = [
            'rates' => $rates,
            'tokens' => [
                'characters_per_text_token' => (int) $tokens['characters_per_text_token'],
                'text_token_variance_ppm' => (int) round((float) $tokens['text_token_variance'] * 1000000),
                'per_reference_image' => (int) $tokens['per_reference_image'],
                'output' => $tokens['output'],
                'reasoning' => $tokens['reasoning'],
            ],
        ];
        Cache::put($this->cacheKey(), $pricing, now()->addMinutes(5));

        return $pricing;
    }

    /**
     * @param  array<string, mixed>  $pricing
     * @return array{minimum: int, maximum: int} USD millionths, rounded outward
     */
    public function estimate(array $pricing, string $prompt, string $size, string $quality, int $referenceCount): array
    {
        $tokens = $pricing['tokens'];
        $rates = $pricing['rates'];
        $charactersPerToken = $tokens['characters_per_text_token'];
        $textTokens = intdiv(mb_strlen($prompt, 'UTF-8') + $charactersPerToken - 1, $charactersPerToken);
        $variance = $tokens['text_token_variance_ppm'];
        $minimumText = intdiv($textTokens * (1000000 - $variance), 1000000);
        $maximumText = intdiv($textTokens * (1000000 + $variance) + 999999, 1000000);
        $fixed = $tokens['output'][$quality][$size] * $rates['output_tokens']
            + $referenceCount * $tokens['per_reference_image'] * $rates['input_image_tokens'];
        $reasoning = $tokens['reasoning'][$quality];

        $minimum = $fixed + $minimumText * $rates['input_text_tokens'] + $reasoning['min'] * $rates['reasoning_tokens'];
        $maximum = $fixed + $maximumText * $rates['input_text_tokens'] + $reasoning['max'] * $rates['reasoning_tokens'];

        $markup = PixelforgeGenerationCost::MARKED_UP_QUARTER_NANODOLLARS_PER_NANODOLLAR;
        $unitsPerMicrodollar = GenerationCredits::UNITS_PER_MICRODOLLAR;

        return [
            'minimum' => intdiv($minimum * $markup, $unitsPerMicrodollar),
            'maximum' => intdiv($maximum * $markup + ($unitsPerMicrodollar - 1), $unitsPerMicrodollar),
        ];
    }

    private function cacheKey(): string
    {
        return 'pixelforge:pricing:'.hash('sha256', $this->url());
    }

    private function url(): string
    {
        return rtrim(config('services.pixelforge.base_url'), '/').'/v1/pricing';
    }
}
