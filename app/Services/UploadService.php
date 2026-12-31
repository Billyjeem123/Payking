<?php

namespace App\Services;

use App\Models\Settings;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class UploadService
{
    private const ALLOWED_LOCAL_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif', 'avif', 'pdf'];

    public function getActiveStorageProvider(): string
    {
        $provider = strtolower(trim((string) Settings::get('image_storage_provider', 'cloudinary')));

        return in_array($provider, ['cloudinary', 'local'], true)
            ? $provider
            : 'cloudinary';
    }

    public function processSingleImageUpload(array $validatedData): array
    {
        $image = $validatedData['image'] ?? null;

        Log::info('Single image upload initiated', [
            'provider' => $this->getActiveStorageProvider(),
            'image_present' => isset($validatedData['image']),
            'image_type' => get_debug_type($image),
            'is_uploaded_file' => $image instanceof UploadedFile,
            'is_valid' => $image instanceof UploadedFile
                ? $image->isValid()
                : false,
            'error_code' => $image instanceof UploadedFile
                ? $image->getError()
                : null,
            'error_message' => $image instanceof UploadedFile
                ? $image->getErrorMessage()
                : null,
        ]);

        if (!$image instanceof UploadedFile || !$image->isValid()) {
            throw new HttpException(
                401,
                'Invalid file provided or upload failed'
            );
        }

        return $this->uploadImage($image);
    }

    public function processMultipleImageUploads(array $validatedData): array
    {
        $images = $validatedData['images'] ?? [];

        Log::info('Multiple image upload initiated', [
            'images_present' => isset($validatedData['images']),
            'images_type'    => get_debug_type($images),
            'total_images'   => is_array($images) ? count($images) : 0,
        ]);

        if (empty($images) || !is_array($images)) {

            Log::warning('Multiple image upload failed: No valid files provided', [
                'images_type' => get_debug_type($images),
            ]);

            throw new HttpException(401, 'No files provided');
        }

        $uploadedImages = [];

        foreach ($images as $index => $image) {

            Log::info('Processing image upload', [
                'image_index'      => $index,
                'image_type'       => get_debug_type($image),
                'is_uploaded_file' => $image instanceof UploadedFile,
                'is_valid'         => $image instanceof UploadedFile
                    ? $image->isValid()
                    : false,
                'file_size'        => $image instanceof UploadedFile && $image->isValid()
                    ? $image->getSize()
                    : null,
                'error_code'       => $image instanceof UploadedFile
                    ? $image->getError()
                    : null,
                'error_message'    => $image instanceof UploadedFile
                    ? $image->getErrorMessage()
                    : null,
            ]);

            if (!$image instanceof UploadedFile || !$image->isValid()) {

                Log::error('Multiple image upload failed: Invalid image', [
                    'image_index' => $index,
                    'image_type'  => get_debug_type($image),
                ]);

                throw new HttpException(
                    401,
                    'Invalid file provided or upload failed'
                );
            }

            try {

                $uploadedImage = $this->uploadImage($image);

                $uploadedImages[] = $uploadedImage;

                Log::info('Image uploaded successfully', [
                    'image_index' => $index,
                    'url_present' => !empty($uploadedImage['url']),
                ]);

            } catch (\Throwable $e) {

                Log::error('Multiple image upload interrupted', [
                    'image_index'     => $index,
                    'exception_type'  => get_class($e),
                    'error_code'      => $e->getCode(),
                    'total_images'    => count($images),
                    'uploaded_images' => count($uploadedImages),
                ]);

                throw $e;
            }
        }

        Log::info('Multiple image uploads completed successfully', [
            'total_images'    => count($images),
            'uploaded_images' => count($uploadedImages),
        ]);

        return $uploadedImages;
    }

    protected function uploadToCloudinary(UploadedFile $image): array
    {
        [$cloudName, $apiKey, $apiSecret] = $this->getCloudinaryCredentials();

        $extension = $image->getClientOriginalExtension();
        $baseName  = time() . '_' . Str::random(10);
        $filename  = $extension ? "{$baseName}.{$extension}" : $baseName;

        $tempPath = $image->getRealPath() ?: $image->getPathname();

        if (empty($tempPath) || !is_readable($tempPath)) {
            Log::error('Uploaded file temporary path is empty or unreadable', [
                'filename'   => $filename,
                'error_code' => $image->getError(),
                'error_msg'  => $image->getErrorMessage(),
            ]);

            throw new HttpException(400, 'Upload failed: ' . $image->getErrorMessage());
        }

        $stream = fopen($tempPath, 'r');

        try {
            $timestamp = time();
            $paramsToSign = [
                'folder'    => 'images',
                'public_id' => $baseName,
                'timestamp' => $timestamp,
            ];
            ksort($paramsToSign);

            $signatureBase = implode('&', array_map(
                fn($key, $value) => "{$key}={$value}",
                array_keys($paramsToSign),
                array_values($paramsToSign)
            ));
            $signature = sha1($signatureBase . $apiSecret);

            // Use /auto/upload with official Cloudinary signed upload params so all image formats & PDFs are supported
            $response = Http::timeout(60)
                ->attach('file', $stream, $filename)
                ->post("https://api.cloudinary.com/v1_1/{$cloudName}/auto/upload", [
                    'api_key'   => $apiKey,
                    'folder'    => 'images',
                    'public_id' => $baseName,
                    'timestamp' => $timestamp,
                    'signature' => $signature,
                ]);

            if ($response->failed()) {
                Log::error('Cloudinary REST upload rejected', [
                    'status'   => $response->status(),
                    'error'    => $response->json('error.message') ?? $response->body(),
                    'filename' => $filename,
                ]);

                throw new HttpException(400, 'Failed to upload file to Cloudinary');
            }

            $data      = $response->json();
            $secureUrl = $data['secure_url'] ?? null;
            $publicId  = $data['public_id'] ?? null;

            if (!$secureUrl) {
                throw new HttpException(400, 'Cloudinary did not return a secure URL');
            }

            return [
                'path' => $publicId ?: "images/{$filename}",
                'url'  => $secureUrl,
            ];
        } catch (HttpException $e) {
            throw $e;
        } catch (Exception $e) {
            Log::error('Cloudinary upload exception', [
                'error'    => $e->getMessage(),
                'filename' => $filename,
            ]);

            throw new HttpException(400, 'Failed to store document in Cloudinary');
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    protected function getCloudinaryCredentials(): array
    {
        $cloudName = config('services.cloudinary.cloud_name');
        $apiKey    = config('services.cloudinary.api_key');
        $apiSecret = config('services.cloudinary.api_secret');

        if (empty($cloudName) || empty($apiKey) || empty($apiSecret)) {
            throw new HttpException(500, 'Cloudinary needs to be configured before uploading files.');
        }

        return [$cloudName, $apiKey, $apiSecret];
    }

    protected function uploadImage(UploadedFile $image): array
    {
        if ($this->getActiveStorageProvider() === 'local') {
            return $this->uploadToLocal($image);
        }

        return $this->uploadToCloudinary($image);
    }

    protected function uploadToLocal(UploadedFile $image): array
    {
        $guessed = strtolower((string) ($image->guessExtension() ?: $image->getClientOriginalExtension()));
        $clientExt = strtolower((string) $image->getClientOriginalExtension());

        if (in_array($guessed, self::ALLOWED_LOCAL_EXTENSIONS, true)) {
            $extension = $guessed;
        } elseif (in_array($clientExt, self::ALLOWED_LOCAL_EXTENSIONS, true)) {
            $extension = $clientExt;
        } else {
            throw new HttpException(422, 'Unsupported file type.');
        }

        $filename = time() . '_' . Str::random(10) . '.' . $extension;

        $storedPath = Storage::disk('public')->putFileAs('images', $image, $filename);

        if (!$storedPath) {
            Log::error('Local server image upload failed', [
                'filename' => $filename,
            ]);

            throw new HttpException(400, 'Failed to store file on local server');
        }

        return [
            'path' => $storedPath,
            'url'  => Storage::disk('public')->url($storedPath),
        ];
    }

    public function uploadCountryFlag(UploadedFile $image): array
    {
        if (!$image->isValid()) {
            throw new HttpException(422, 'Invalid country flag image.');
        }

        return $this->uploadImage($image);
    }
}
