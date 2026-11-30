<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyPixelforgeSignature
{
    private const SIGNATURE_TOLERANCE_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        $secret = config('services.pixelforge.webhook_secret');
        if (! is_string($secret) || $secret === '') {
            return response()->json(['message' => 'Webhook is unavailable.'], 503);
        }

        $payload = $request->getContent();

        if (! $this->hasValidSignature($request->header('Pixelforge-Signature', ''), $payload, $secret)) {
            return response()->json(['message' => 'Invalid Pixelforge signature.'], 400);
        }

        return $next($request);
    }

    private function hasValidSignature(string $header, string $payload, string $secret): bool
    {
        $fields = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if (array_key_exists($key, $fields)) {
                return false;
            }

            $fields[$key] = $value;
        }

        $timestamp = $fields['t'] ?? '';
        $signature = $fields['v1'] ?? '';

        if (! preg_match('/\A[0-9]{1,12}\z/', $timestamp)
            || ! preg_match('/\A[0-9a-f]{64}\z/', $signature)
            || abs(now()->getTimestamp() - (int) $timestamp) > self::SIGNATURE_TOLERANCE_SECONDS) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

        return hash_equals($expected, $signature);
    }
}
