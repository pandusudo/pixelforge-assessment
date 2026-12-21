<?php

namespace Tests\Feature;

use App\Actions\Pixelforge\RecordWebhook;
use App\Jobs\ArchiveGenerationImage;
use App\Models\User;
use App\Services\GenerationImages;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GenerationImageTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://pixelforge.promptedit.dev/images/gen_image.png?signature=test';

    public function test_owner_can_download_and_preview_after_the_provider_link_expires(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $id = $this->createImageResult($owner);
        $png = file_get_contents(public_path('apple-touch-icon.png'));
        Http::preventStrayRequests();
        Http::fake([self::URL => Http::response($png, 200, ['Content-Type' => 'image/png'])]);

        $download = route('generations.download', $id);
        $preview = route('generations.image', $id);
        $this->getJson($download)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson($download)->assertNotFound();

        $response = $this->actingAs($owner)->get($download)->assertDownload("reimagine-{$id}.png");
        $this->assertSame($png, $response->streamedContent());

        $this->travel(2)->minutes();
        $this->getJson(route('generations.show', $id))
            ->assertJsonPath('imageUrl', route('generations.image', $id, absolute: false))
            ->assertJsonPath('imagePending', false);
        $this->assertSame($png, $this->get($preview)->assertOk()->streamedContent());
        $this->get($download)->assertDownload("reimagine-{$id}.png");
        $this->actingAs(User::factory()->create())->get($preview)->assertNotFound();
        Http::assertSentCount(1);
    }

    public function test_unavailable_and_non_png_images_are_not_archived(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $id = $this->createImageResult($owner);
        $this->actingAs($owner);
        Http::preventStrayRequests();
        Http::fake([self::URL => Http::response('not a PNG')]);

        $this->get(route('generations.download', $id))->assertServiceUnavailable();
        $this->assertDatabaseHas('generations', ['id' => $id, 'image_archived_at' => null]);
        $this->travel(2)->minutes();
        $this->get(route('generations.download', $id))->assertGone();
        Http::assertSentCount(1);
    }

    public function test_scheduler_retries_and_account_deletion_removes_the_archive(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $id = $this->createImageResult($owner, 15);
        $png = file_get_contents(public_path('apple-touch-icon.png'));
        Http::preventStrayRequests();
        Http::fake([self::URL => Http::sequence()->pushStatus(503)->push($png)]);

        $images = app(GenerationImages::class);
        $images->archiveDue();
        $images->archiveDue();
        Http::assertSentCount(1);

        $this->travel(5)->minutes();
        $images->archiveDue();
        Http::assertSentCount(2);

        $path = GenerationImages::directory($owner->id)."/{$id}.png";
        Storage::disk('local')->assertExists($path);
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');
        Storage::disk('local')->assertMissing($path);
    }

    public function test_success_queues_archive_after_commit_on_the_configured_disk(): void
    {
        Queue::fake();
        config(['filesystems.generation_images_disk' => 'archive']);
        Storage::fake('archive');
        $owner = User::factory()->create();
        $generation = $owner->generations()->create(['pixelforge_id' => 'gen_image', 'prompt' => 'Test']);
        $snapshot = (object) ['id' => 'gen_image', 'status' => 'succeeded', 'image_url' => self::URL];

        DB::transaction(function () use ($snapshot): void {
            app(RecordWebhook::class)->handle('evt_image', 'generation.succeeded', '{}', $snapshot);
            Queue::assertNotPushed(ArchiveGenerationImage::class);
        });
        app(RecordWebhook::class)->handle('evt_image', 'generation.succeeded', '{}', $snapshot);
        Queue::assertPushed(ArchiveGenerationImage::class, 1);

        Http::preventStrayRequests();
        Http::fake([self::URL => Http::response(file_get_contents(public_path('apple-touch-icon.png')))]);
        $job = new ArchiveGenerationImage($generation->id);
        app()->call($job->handle(...));
        app()->call($job->handle(...));

        Storage::disk('archive')->assertExists(GenerationImages::directory($owner->id)."/{$generation->id}.png");
        Http::assertSentCount(1);
    }

    public function test_cloud_preview_and_download_redirect_only_for_the_owner(): void
    {
        config(['filesystems.generation_images_disk' => 'archive']);
        $owner = User::factory()->create();
        $id = $this->createImageResult($owner);
        $path = GenerationImages::directory($owner->id)."/{$id}.png";
        $disk = \Mockery::mock(AwsS3V3Adapter::class);
        $disk->shouldReceive('exists')->with($path)->andReturnTrue();
        foreach (['inline', 'attachment'] as $disposition) {
            $disk->shouldReceive('temporaryUrl')->once()->with(
                $path,
                \Mockery::type(\DateTimeInterface::class),
                [
                    'ResponseContentType' => 'image/png',
                    'ResponseContentDisposition' => $disposition.'; filename="reimagine-'.$id.'.png"',
                    'ResponseCacheControl' => 'private, no-store',
                ],
            )->andReturn("https://archive.example/{$disposition}");
        }
        Storage::set('archive', $disk);

        $this->actingAs(User::factory()->create())->get(route('generations.image', $id))->assertNotFound();
        $this->get(route('generations.download', $id))->assertNotFound();
        $this->actingAs($owner)->get(route('generations.image', $id))->assertRedirect('https://archive.example/inline');
        $this->get(route('generations.download', $id))->assertRedirect('https://archive.example/attachment');
    }

    private function createImageResult(User $owner, int $expiresInMinutes = 1): int
    {
        $generation = $owner->generations()->create(['pixelforge_id' => 'gen_image', 'prompt' => 'Test image']);
        DB::table('pixelforge_generation_states')->insert([
            'id' => 'gen_image',
            'status' => 'succeeded',
            'snapshot' => json_encode([
                'image_url' => self::URL,
                'image_url_expires_at' => now()->addMinutes($expiresInMinutes)->toISOString(),
            ]),
            'updated_at' => now(),
        ]);

        return $generation->id;
    }
}
