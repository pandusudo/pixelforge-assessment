<?php

namespace Tests\Fixtures;

class PixelforgePricing
{
    public const URL = 'https://pixelforge.promptedit.dev/v1/pricing';

    public static function billedUsage(): array
    {
        return [
            'usage' => [
                'input_text_tokens' => 115,
                'input_image_tokens' => 1530,
                'output_tokens' => 6450,
                'reasoning_tokens' => 8000,
                'total_tokens' => 16095,
            ],
            'rates' => self::payload()['rates'],
        ];
    }

    public static function payload(string $outputRate = '40.00'): array
    {
        return [
            'object' => 'pricing',
            'currency' => 'usd',
            'unit' => 'per_1m_tokens',
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => $outputRate,
                'reasoning_tokens' => '12.50',
            ],
            'tokens' => [
                'characters_per_text_token' => 4,
                'text_token_variance' => 0.15,
                'per_reference_image' => 765,
                'output' => [
                    'low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420],
                    'medium' => ['1024x1024' => 1100, '1536x1024' => 1650, '1024x1536' => 1650],
                    'high' => ['1024x1024' => 4300, '1536x1024' => 6450, '1024x1536' => 6450],
                ],
                'reasoning' => [
                    'low' => ['min' => 0, 'max' => 500],
                    'medium' => ['min' => 200, 'max' => 2000],
                    'high' => ['min' => 1000, 'max' => 8000],
                ],
            ],
        ];
    }
}
