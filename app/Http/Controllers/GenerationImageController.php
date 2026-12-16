<?php

namespace App\Http\Controllers;

use App\Services\GenerationImages;
use App\Services\GenerationResults;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class GenerationImageController
{
    public function __construct(private GenerationResults $results, private GenerationImages $images) {}

    public function show(Request $request, int $generation): StreamedResponse
    {
        $result = $this->results->query($request->user()->id)->findOrFail($generation);
        $path = $this->images->path($result);
        abort_unless($result->getAttribute('status') === 'succeeded' && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, $this->filename($generation), $this->headers());
    }

    public function download(Request $request, int $generation): StreamedResponse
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

        return Storage::disk('local')->download($path, $this->filename($generation), $this->headers());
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
