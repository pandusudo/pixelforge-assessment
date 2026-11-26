<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PromptModerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.openai.key' => 'test-key']);
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
    }

    public static function decisions(): array
    {
        return [
            'allowed' => [[], 204],
            'violence outside policy' => [['violence' => true], 204],
            'sexual' => [['sexual' => true], 422],
            'sexual minors' => [['sexual/minors' => true], 422],
            'hate' => [['hate' => true], 422],
            'threatening hate' => [['hate/threatening' => true], 422],
            'graphic violence' => [['violence/graphic' => true], 422],
            'malformed' => [['sexual' => null], 503],
        ];
    }

    #[DataProvider('decisions')]
    public function test_moderation_decisions(array $overrides, int $status): void
    {
        $categories = array_replace(array_fill_keys([
            'sexual', 'sexual/minors', 'hate', 'hate/threatening', 'violence/graphic',
        ], false), $overrides);

        Http::fake(['https://api.openai.com/v1/moderations' => Http::response([
            'results' => [['flagged' => true, 'categories' => $categories]],
        ])]);

        $response = $this->postJson('/generate/moderation', ['prompt' => '  Kucing hitam  '])
            ->assertStatus($status);

        if ($status === 422) {
            $response->assertJsonValidationErrors('prompt');
        }

        Http::assertSent(fn ($request) => $request['model'] === 'omni-moderation-latest'
            && $request['input'] === 'Kucing hitam');
    }

    public function test_model_and_blocked_categories_can_be_configured(): void
    {
        config([
            'services.openai.moderation_model' => 'configured-model',
            'services.openai.blocked_categories' => ['violence'],
        ]);

        Http::fake(['https://api.openai.com/v1/moderations' => Http::response([
            'results' => [['categories' => ['violence' => true]]],
        ])]);

        $this->postJson('/generate/moderation', ['prompt' => 'Kucing'])
            ->assertUnprocessable()->assertJsonValidationErrors('prompt');

        Http::assertSent(fn ($request) => $request['model'] === 'configured-model');
    }

    public function test_invalid_input_is_rejected_before_moderation(): void
    {
        Http::fake();

        foreach (['  ', ['invalid'], str_repeat('é', 2001)] as $prompt) {
            $this->postJson('/generate/moderation', ['prompt' => $prompt])
                ->assertUnprocessable()->assertJsonValidationErrors('prompt');
        }

        Http::assertNothingSent();
    }

    public function test_missing_key_returns_service_unavailable(): void
    {
        config(['services.openai.key' => '']);
        Http::fake();

        $this->postJson('/generate/moderation', ['prompt' => 'Kucing'])->assertStatus(503);

        Http::assertNothingSent();
    }

    public function test_connection_failure_returns_service_unavailable(): void
    {
        Http::fake(fn () => throw new ConnectionException('Timed out'));

        $this->postJson('/generate/moderation', ['prompt' => 'Kucing'])->assertStatus(503);
    }

    public function test_provider_error_returns_service_unavailable(): void
    {
        Http::fake(['https://api.openai.com/v1/moderations' => Http::response([], 429)]);

        $this->postJson('/generate/moderation', ['prompt' => 'Kucing'])->assertStatus(503);
    }
}
