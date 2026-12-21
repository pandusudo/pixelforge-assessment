<?php

namespace App\Services;

use App\Jobs\ArchiveGenerationImage;
use App\Models\Generation;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class GenerationImages
{
    private const MAX_BYTES = 16 * 1024 * 1024;

    public function __construct(private GenerationResults $results) {}

    public function disk(): FilesystemAdapter
    {
        return Storage::disk(config('filesystems.generation_images_disk'));
    }

    public function existingDisk(string $path): ?FilesystemAdapter
    {
        $disk = $this->disk();
        if ($disk->exists($path)) {
            return $disk;
        }

        $local = Storage::disk('local');

        return config('filesystems.generation_images_disk') !== 'local' && $local->exists($path) ? $local : null;
    }

    public function deleteForUser(int $userId): void
    {
        $this->disk()->deleteDirectory(self::directory($userId));
        if (config('filesystems.generation_images_disk') !== 'local') {
            Storage::disk('local')->deleteDirectory(self::directory($userId));
        }
    }

    public static function directory(int $userId): string
    {
        return "generation-images/{$userId}";
    }

    public function path(Generation $generation): string
    {
        return self::directory($generation->user_id)."/{$generation->id}.png";
    }

    public function archive(Generation $generation): ?string
    {
        $path = $this->path($generation);
        if ($this->existingDisk($path) !== null) {
            $this->markArchived($generation);

            return $path;
        }

        $url = $this->results->providerImageUrl($generation);
        if ($url === null || ! $this->matchesProvider($url, $generation->pixelforge_id)) {
            return null;
        }

        return Cache::lock("generation-image:{$generation->id}", 60)->block(10, function () use ($generation, $path, $url) {
            $disk = $this->disk();

            if ($disk->exists($path)) {
                $this->markArchived($generation);

                return $path;
            }

            $temporary = tmpfile();
            if ($temporary === false) {
                throw new RuntimeException('Could not open temporary image file.');
            }

            try {
                $this->fetchPng($url, $temporary);

                return DB::transaction(function () use ($generation, $disk, $path, $temporary) {
                    $row = Generation::query()->where('user_id', $generation->user_id)->lockForUpdate()->find($generation->id);
                    if ($row === null) {
                        return null;
                    }

                    rewind($temporary);
                    if (config('filesystems.generation_images_disk') !== 'local') {
                        if (! $disk->put($path, $temporary, ['ContentType' => 'image/png'])) {
                            throw new RuntimeException('Could not save generation image.');
                        }

                        $this->markArchived($row);

                        return $path;
                    }

                    $pending = $path.'.partial';
                    try {
                        if (! $disk->put($pending, $temporary) || ! $disk->move($pending, $path)) {
                            throw new RuntimeException('Could not save generation image.');
                        }
                    } finally {
                        $disk->delete($pending);
                    }

                    $this->markArchived($row);

                    return $path;
                });
            } finally {
                fclose($temporary);
            }
        });
    }

    public function archiveDue(bool $enqueue = false): void
    {
        $this->results->snapshotQuery()
            ->where('states.status', 'succeeded')
            ->where('states.updated_at', '>=', now()->subDay())
            ->whereNull('generations.image_archived_at')
            ->where(fn ($query) => $query->whereNull('generations.image_archive_next_attempt_at')
                ->orWhere('generations.image_archive_next_attempt_at', '<=', now()))
            ->orderBy('generations.id')
            ->limit(5)
            ->get()
            ->each(function (Generation $generation) use ($enqueue): void {
                try {
                    if ($enqueue && $this->results->providerImageUrl($generation) !== null) {
                        ArchiveGenerationImage::dispatch($generation->id);

                        return;
                    }

                    if (! $enqueue && $this->archive($generation) !== null) {
                        return;
                    }
                } catch (Throwable $exception) {
                    Log::warning('Could not archive generation image.', [
                        'generation_id' => $generation->id,
                        'error_type' => $exception::class,
                    ]);
                }

                Generation::query()->whereKey($generation->id)->whereNull('image_archived_at')
                    ->update(['image_archive_next_attempt_at' => now()->addMinutes(5)]);
            });
    }

    private function markArchived(Generation $generation): void
    {
        if ($generation->image_archived_at === null) {
            Generation::query()->whereKey($generation->id)->whereNull('image_archived_at')
                ->update(['image_archived_at' => now(), 'image_archive_next_attempt_at' => null]);
        }
    }

    private function matchesProvider(string $url, string $providerId): bool
    {
        $image = parse_url($url);
        $provider = parse_url((string) config('services.pixelforge.base_url'));

        return is_array($image) && is_array($provider)
            && in_array($image['scheme'] ?? null, ['https', 'http'], true)
            && $image['scheme'] === ($provider['scheme'] ?? null)
            && strtolower($image['host'] ?? '') === strtolower($provider['host'] ?? '')
            && ($image['port'] ?? null) === ($provider['port'] ?? null)
            && ! isset($image['user']) && ! isset($image['pass'])
            && ($image['path'] ?? null) === '/images/'.rawurlencode($providerId).'.png';
    }

    /** @param resource $temporary */
    private function fetchPng(string $url, $temporary): void
    {
        $deadline = microtime(true) + 8;
        $response = Http::withoutRedirecting()->connectTimeout(3)->timeout(8)
            ->withOptions(['stream' => true, 'read_timeout' => 2, 'decode_content' => false])
            ->get($url);
        $stream = $response->toPsrResponse()->getBody();

        try {
            if (! $response->ok() || (int) $response->header('Content-Length') > self::MAX_BYTES) {
                throw new RuntimeException('Image response unavailable.');
            }

            $bytes = 0;
            while (! $stream->eof()) {
                $chunk = $stream->read(65536);
                $bytes += strlen($chunk);
                if ($bytes > self::MAX_BYTES || microtime(true) > $deadline || fwrite($temporary, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException('Image transfer exceeded its limits.');
                }
            }

            $metadata = stream_get_meta_data($temporary);
            $uri = $metadata['uri'] ?? null;
            $image = is_string($uri) ? @getimagesize($uri) : false;
            if (($image[2] ?? null) !== IMAGETYPE_PNG) {
                throw new RuntimeException('Expected a PNG image.');
            }
        } finally {
            $stream->close();
        }
    }
}
