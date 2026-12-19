<?php

namespace App\Services;

use App\Helpers\KycLogger;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ImageUrlConverter
{
    /**
     * Fetches a remote KYC image or document URL and stores it permanently on Cloudinary.
     */
    public function saveImageFromUrl(?string $url): ?string
    {
        if (empty($url) || strlen($url) < 10) {
            return null;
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
}
