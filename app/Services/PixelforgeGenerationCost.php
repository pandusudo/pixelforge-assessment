<?php

namespace App\Services;

use stdClass;

class PixelforgeGenerationCost
{
    public const MARKED_UP_QUARTER_NANODOLLARS_PER_NANODOLLAR = 5;

    private const TOKEN_TYPES = ['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'];

    /**
     * @return array{provider_cost_nanodollars: int, actual_cost_quarter_nanodollars: int}|null
     */
    public function calculate(string $status, ?stdClass $snapshot): ?array
    {
        $providerCost = match ($status) {
            'succeeded' => $this->calculateProviderCost($snapshot),
            'failed' => 0,
            default => null,
        };

        if ($providerCost === null) {
            return null;
        }

        return [
            'provider_cost_nanodollars' => $providerCost,
            // One provider nanodollar becomes five quarter-nanodollars with the markup.
            'actual_cost_quarter_nanodollars' => $providerCost * self::MARKED_UP_QUARTER_NANODOLLARS_PER_NANODOLLAR,
        ];
    }

    private function calculateProviderCost(?stdClass $snapshot): ?int
    {
        $cost = 0;
        $maximumCost = intdiv(PHP_INT_MAX, self::MARKED_UP_QUARTER_NANODOLLARS_PER_NANODOLLAR);

        foreach (self::TOKEN_TYPES as $type) {
            $tokens = $snapshot->usage->{$type} ?? null;
            $rate = $this->rateInNanodollars($snapshot->rates->{$type} ?? null);

            if (! is_int($tokens) || $tokens < 0 || $rate === null) {
                return null;
            }

            if ($rate > 0 && $tokens > intdiv($maximumCost - $cost, $rate)) {
                return null;
            }

            $cost += $tokens * $rate;
        }

        return $cost;
    }

    private function rateInNanodollars(mixed $rate): ?int
    {
        if (! is_string($rate) || ! preg_match('/\A([0-9]+)(?:\.([0-9]{1,3})0*)?\z/', $rate, $parts)) {
            return null;
        }

        // USD per million tokens is exactly one thousand times the rate in nanodollars per token.
        $digits = ltrim($parts[1].str_pad($parts[2] ?? '', 3, '0'), '0');
        $integer = filter_var($digits === '' ? '0' : $digits, FILTER_VALIDATE_INT);

        return $integer === false ? null : $integer;
    }
}
