<?php

namespace Tests\Feature;

use App\Actions\Pixelforge\SyncGeneration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\PixelforgePricing;
use Tests\TestCase;

class GenerationStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_is_only_available_to_the_owner_of_an_accepted_generation(): void
    {
        $owner = User::factory()->create();
        $generation = $owner->generations()->create(['pixelforge_id' => 'gen_private', 'prompt' => 'Private']);
        $unconfirmed = $owner->generations()->create(['prompt' => 'Unconfirmed']);

        $this->getJson(route('generations.show', $generation))->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson(route('generations.show', $generation))->assertNotFound();
        $this->actingAs($owner)->getJson(route('generations.show', $unconfirmed))->assertNotFound();
        $this->getJson(route('generations.show', $generation))->assertOk()->assertJsonPath('status', 'Queued');
    }

    public function test_status_reads_latest_snapshot_and_cost_without_contacting_pixelforge(): void
    {
        Http::preventStrayRequests();
        $this->freezeTime();
        $owner = User::factory()->create();
        $generation = $owner->generations()->create([
            'pixelforge_id' => 'gen_result',
            'prompt' => 'Result',
            'estimate_minimum_microdollars' => 10000,
            'estimate_maximum_microdollars' => 91525,
        ]);
        $url = route('generations.show', $generation);
        $this->actingAs($owner)->getJson($url)->assertOk()
            ->assertJsonPath('status', 'Queued')
            ->assertJsonPath('estimate', ['minimum' => '0.01', 'maximum' => '0.091525'])
            ->assertJsonPath('actualCost', null);

        $this->sync('gen_result', 'processing');
        $this->getJson($url)->assertOk()->assertJsonPath('status', 'Processing');

        $imageUrl = 'https://pixelforge.promptedit.dev/images/gen_result.png?signature=test';
        $this->sync('gen_result', 'succeeded', [
            'image_url' => $imageUrl,
            'image_url_expires_at' => now()->addMinute()->toISOString(),
            ...PixelforgePricing::billedUsage(),
        ]);
        $this->getJson($url)->assertOk()
            ->assertJsonPath('status', 'Succeeded')
            ->assertJsonPath('imageUrl', $imageUrl)
            ->assertJsonPath('imagePending', true)
            ->assertJsonPath('actualCost', '0.46734375');

        $this->travel(2)->minutes();
        $this->getJson($url)->assertOk()
            ->assertJsonPath('imageUrl', null)
            ->assertJsonPath('imagePending', true)
            ->assertJsonPath('actualCost', '0.46734375');

        $this->travel(4)->minutes();
        $this->getJson($url)->assertJsonPath('imagePending', false);
    }

    public function test_failed_generation_shows_a_message_and_zero_cost(): void
    {
        $user = User::factory()->create();
        $generation = $user->generations()->create(['pixelforge_id' => 'gen_failed', 'prompt' => 'Failure']);
        $this->sync('gen_failed', 'failed', ['error' => ['code' => 'generation_failed']]);

        $this->actingAs($user)->getJson(route('generations.show', $generation))->assertOk()
            ->assertJsonPath('status', 'Failed')
            ->assertJsonPath('imageUrl', null)
            ->assertJsonPath('actualCost', '0.00')
            ->assertJsonPath('errorMessage', 'Pixelforge could not generate an image from this prompt.');
    }

    private function sync(string $id, string $status, array $snapshot = []): void
    {
        $object = json_decode(json_encode(['id' => $id, 'status' => $status] + $snapshot, JSON_THROW_ON_ERROR));
        DB::transaction(fn () => app(SyncGeneration::class)->handle($object, null));
    }
}
