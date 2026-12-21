<?php

namespace App\Http\Controllers;

use App\Services\GenerationImages;
use App\Services\GenerationResults;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class GenerationImageController
{
    public function __construct(private GenerationResults $results, private GenerationImages $images) {}

    public function show(Request $request, int $generation): Response
    {
        $result = $this->results->query($request->user()->id)->findOrFail($generation);
        $path = $this->images->path($result);
        abort_unless($result->getAttribute('status') === 'succeeded', 404);
        $disk = $this->images->existingDisk($path);
        abort_if($disk === null, 404);

        return $this->serve($disk, $path, $generation, 'inline');
    }

    public function download(Request $request, int $generation): Response
    {
        $result = $this->results->query($request->user()->id)->findOrFail($generation);
        abort_unless($result->getAttribute('status') === 'succeeded', 404);

        try {
            $path = $this->images->archive($result);
        } catch (Throwable $exception) {
            Log::warning('Could not download generation image.', [
                'generation_id' => $generation,
                'error_type' => $exception::class,
            ]);
            abort(503, 'Could not download this image. Please try again.');
        }

        abort_if($path === null, 410, 'This image is unavailable or has expired.');

        $disk = $this->images->existingDisk($path);
        abort_if($disk === null, 410);

        return $this->serve($disk, $path, $generation, 'attachment');
    }

    private function serve(FilesystemAdapter $disk, string $path, int $generation, string $disposition): Response
    {
        $filename = $this->filename($generation);
        if ($disk instanceof AwsS3V3Adapter) {
            return redirect()->away($disk->temporaryUrl($path, now()->addMinutes(5), [
                'ResponseContentType' => 'image/png',
                'ResponseContentDisposition' => $disposition.'; filename="'.$filename.'"',
                'ResponseCacheControl' => 'private, no-store',
            ]), headers: ['Cache-Control' => 'private, no-store']);
        }

        return $disk->response($path, $filename, $this->headers(), $disposition);
    }

    private function filename(int $generation): string
    {
        return "reimagine-{$generation}.png";
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }
}
