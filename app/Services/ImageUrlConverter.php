<?php

namespace App\Services;

use App\Helpers\KycLogger;
use App\Models\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ImageUrlConverter
{
    /**
     * Fetches a remote KYC image or document URL and stores it using the active image storage provider (Cloudinary or local).
     */
    public function saveImageFromUrl(?string $url): ?string
    {
        if (empty($url) || strlen($url) < 10) {
            return null;
        }

        $provider = strtolower(trim((string) Settings::get('image_storage_provider', 'cloudinary')));
        if ($provider === 'local') {
            return $this->saveImageToLocal($url);
        }

        if (str_contains($url, 'res.cloudinary.com')) {
            return $url;
        }

        $cloudName = config('services.cloudinary.cloud_name');
        $apiKey    = config('services.cloudinary.api_key');
        $apiSecret = config('services.cloudinary.api_secret');

        if (empty($cloudName) || empty($apiKey) || empty($apiSecret)) {
            throw new HttpException(500, 'Cloudinary needs to be configured before saving KYC images.');
        }

        $publicId = Str::random(6) . '_' . time();

        try {
            $response = Http::withBasicAuth($apiKey, $apiSecret)
                ->asForm()
                ->timeout(30)
                ->post("https://api.cloudinary.com/v1_1/{$cloudName}/auto/upload", [
                    'file'      => $url,
                    'folder'    => 'kyc_images',
                    'public_id' => $publicId,
                ]);

            if ($response->failed()) {
                KycLogger::error("Cloudinary KYC upload failed with HTTP " . $response->status(), [
                    'url'   => $url,
                    'error' => $response->json('error.message') ?? $response->body(),
                ]);
                return null;
            }

            return $response->json('secure_url');
        } catch (\Throwable $e) {
            KycLogger::error("Fallback catch triggered for Cloudinary KYC upload: " . $e->getMessage(), [
                'url' => $url,
            ]);
            return null;
        }
    }

    protected function saveImageToLocal(string $url): ?string
    {
        if (str_contains($url, '/storage/kyc_images/')) {
            return $url;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            KycLogger::error('Local KYC image rejected due to unsupported URL scheme', [
                'url' => $url,
            ]);
            return null;
        }

        try {
            $response = Http::timeout(30)->get($url);

            if ($response->failed() || empty($response->body())) {
                KycLogger::error('Local KYC image download failed', [
                    'url'    => $url,
                    'status' => $response->status(),
                ]);
                return null;
            }

            $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
            $extension = match ($contentType) {
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
                'application/pdf' => 'pdf',
                default => 'jpg',
            };

            $path = 'kyc_images/' . Str::random(6) . '_' . time() . '.' . $extension;
            Storage::disk('public')->put($path, $response->body());

            return Storage::disk('public')->url($path);
        } catch (\Throwable $e) {
            KycLogger::error('Local KYC image save failed: ' . $e->getMessage(), [
                'url' => $url,
            ]);
            return null;
        }
    }
}
