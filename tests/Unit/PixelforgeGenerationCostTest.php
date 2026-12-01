<?php

namespace Tests\Unit;

use App\Services\PixelforgeGenerationCost;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Fixtures\PixelforgePricing;

class PixelforgeGenerationCostTest extends TestCase
{
    public function test_markup_preserves_a_fraction_of_one_nanodollar(): void
    {
        $snapshot = $this->snapshot();
        $snapshot->usage = (object) [
            'input_text_tokens' => 1,
            'input_image_tokens' => 0,
            'output_tokens' => 0,
            'reasoning_tokens' => 0,
        ];
        $snapshot->rates->input_text_tokens = '0.001000';

        $this->assertSame([
            'provider_cost_nanodollars' => 1,
            'actual_cost_quarter_nanodollars' => 5,
        ], (new PixelforgeGenerationCost)->calculate('succeeded', $snapshot));
    }

    public static function invalidBillingValues(): array
    {
        return [
            'negative tokens' => ['usage', -1],
            'fractional tokens' => ['usage', 1.5],
            'string token count' => ['usage', '1'],
            'overflowing token cost' => ['usage', PHP_INT_MAX],
            'rate overflow' => ['rates', (string) PHP_INT_MAX],
            'negative rate' => ['rates', '-1.00'],
            'sub-nanodollar rate' => ['rates', '0.0001'],
        ];
    }

    #[DataProvider('invalidBillingValues')]
    public function test_invalid_billable_values_leave_the_cost_unknown(string $field, mixed $value): void
    {
        $snapshot = $this->snapshot();
        $snapshot->{$field}->input_text_tokens = $value;

        $this->assertNull((new PixelforgeGenerationCost)->calculate('succeeded', $snapshot));
    }

    private function snapshot(): \stdClass
    {
        return json_decode(json_encode(PixelforgePricing::billedUsage(), JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);
    }
}
