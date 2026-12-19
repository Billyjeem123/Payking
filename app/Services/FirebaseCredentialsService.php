<?php

namespace App\Services;

use App\Helpers\BillLogger;
use App\Models\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Kreait\Firebase\Factory;
use Throwable;

class FirebaseCredentialsService
{
    public const KEY_ENCRYPTED_JSON = 'firebase_service_account_encrypted';
    public const KEY_PROJECT_ID     = 'firebase_project_id';
    public const KEY_CLIENT_EMAIL   = 'firebase_client_email';
    public const KEY_UPDATED_AT     = 'firebase_credentials_updated_at';
    public const KEY_VAPID_KEY      = 'firebase_vapid_key';

    private const CACHE_KEY = 'firebase_service_account_cache_v1';

    /**
     * Resolve Firebase service account credentials dynamically across the entire app:
     *  1. Encrypted JSON uploaded via Admin Push Notification Settings (Settings table)
     *  2. FIREBASE_CREDENTIALS_BASE64 env variable
     *  3. Local config/firebase.json file
     *
     * @return array<string, mixed>|string|null
     */
    public function resolveServiceAccount(): array|string|null
    {
        // 1. Database-stored encrypted credentials (cached briefly; invalidated immediately on save/clear)
        try {
            $fromDb = Cache::remember(self::CACHE_KEY, now()->addMinutes(5), function () {
                $encrypted = Settings::get(self::KEY_ENCRYPTED_JSON);
                if (!is_string($encrypted) || trim($encrypted) === '') {
                    return null;
                }

                $decrypted = Crypt::decryptString($encrypted);
                $decoded   = json_decode($decrypted, true);

                return is_array($decoded) ? $decoded : null;
            });

            if (is_array($fromDb) && !empty($fromDb['private_key'])) {
                return $fromDb;
            }
        } catch (Throwable $e) {
            BillLogger::error('Failed reading encrypted Firebase credentials from DB: ' . $e->getMessage());
        }

        // 2. Base64-encoded env variable (DigitalOcean App Platform / PaaS)
        $base64 = (string) config('services.firebase.credentials_base64', '');
        if ($base64 !== '') {
            $decodedJson = base64_decode($base64, true);
            if ($decodedJson !== false) {
                $decoded = json_decode($decodedJson, true);
                if (is_array($decoded) && !empty($decoded['private_key'])) {
                    return $decoded;
                }
            }
        }

        // 3. Local file path fallback (config/firebase.json)
        $path = (string) (
            config('services.firebase.credentials')
            ?: config('services.firebase.service_account_path')
            ?: config_path('firebase.json')
        );

        if ($path !== '' && file_exists($path)) {
            return $path;
        }

        return null;
    }

    /**
     * Validate, test, encrypt, and persist a Firebase service account JSON string into Settings.
     *
     * @return array{project_id: string, client_email: string}
     */
    public function saveFromJson(string $rawJson, ?string $vapidKey = null): array
    {
        $decoded = json_decode($rawJson, true);
        if (!is_array($decoded)) {
            throw new \InvalidArgumentException('Uploaded file is not valid JSON.');
        }

        if (($decoded['type'] ?? null) !== 'service_account') {
            throw new \InvalidArgumentException('JSON must be a Firebase service account file ("type": "service_account").');
        }

        $required = ['project_id', 'private_key', 'client_email'];
        foreach ($required as $field) {
            if (empty($decoded[$field]) || !is_string($decoded[$field])) {
                throw new \InvalidArgumentException("Firebase service account JSON is missing required field: {$field}.");
            }
        }

        // Verify the credentials can initialize Firebase Messaging before persisting
        try {
            (new Factory())->withServiceAccount($decoded)->createMessaging();
        } catch (Throwable $e) {
            throw new \InvalidArgumentException('Firebase rejected the service account credentials: ' . $e->getMessage(), 0, $e);
        }

        Settings::set(self::KEY_ENCRYPTED_JSON, Crypt::encryptString($rawJson));
        Settings::set(self::KEY_PROJECT_ID, (string) $decoded['project_id']);
        Settings::set(self::KEY_CLIENT_EMAIL, (string) $decoded['client_email']);
        Settings::set(self::KEY_UPDATED_AT, now()->toDateTimeString());

        if ($vapidKey !== null && trim($vapidKey) !== '') {
            Settings::set(self::KEY_VAPID_KEY, trim($vapidKey));
        }

        Cache::forget(self::CACHE_KEY);

        return [
            'project_id'   => (string) $decoded['project_id'],
            'client_email' => (string) $decoded['client_email'],
        ];
    }

    /**
     * Update only the public Web Push VAPID key.
     */
    public function saveVapidKey(?string $vapidKey): void
    {
        Settings::set(self::KEY_VAPID_KEY, $vapidKey !== null ? trim($vapidKey) : '');
    }

    /**
     * Remove DB-stored Firebase credentials (reverts to env/file fallback).
     */
    public function clear(): void
    {
        Settings::whereIn('key', [
            self::KEY_ENCRYPTED_JSON,
            self::KEY_PROJECT_ID,
            self::KEY_CLIENT_EMAIL,
            self::KEY_UPDATED_AT,
        ])->delete();

        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Safe, non-secret status summary for the admin dashboard (never exposes private_key).
     */
    public function getStatusSummary(): array
    {
        $vapidKey = (string) Settings::get(self::KEY_VAPID_KEY, '');

        $hasDb = !empty(Settings::get(self::KEY_ENCRYPTED_JSON));
        if ($hasDb) {
            return [
                'configured'   => true,
                'source'       => 'database',
                'project_id'   => Settings::get(self::KEY_PROJECT_ID),
                'client_email' => Settings::get(self::KEY_CLIENT_EMAIL),
                'updated_at'   => Settings::get(self::KEY_UPDATED_AT),
                'vapid_key'    => $vapidKey,
            ];
        }

        $base64 = (string) config('services.firebase.credentials_base64', '');
        if ($base64 !== '') {
            $decoded = json_decode((string) base64_decode($base64, true), true);
            if (is_array($decoded) && !empty($decoded['private_key'])) {
                return [
                    'configured'   => true,
                    'source'       => 'env',
                    'project_id'   => $decoded['project_id'] ?? null,
                    'client_email' => $decoded['client_email'] ?? null,
                    'updated_at'   => null,
                    'vapid_key'    => $vapidKey,
                ];
            }
        }

        $path = (string) (config('services.firebase.credentials') ?: config_path('firebase.json'));
        if ($path !== '' && file_exists($path)) {
            $decoded = json_decode((string) @file_get_contents($path), true);
            return [
                'configured'   => true,
                'source'       => 'file',
                'project_id'   => is_array($decoded) ? ($decoded['project_id'] ?? null) : null,
                'client_email' => is_array($decoded) ? ($decoded['client_email'] ?? null) : null,
                'updated_at'   => null,
                'vapid_key'    => $vapidKey,
            ];
        }

        return [
            'configured'   => false,
            'source'       => 'none',
            'project_id'   => null,
            'client_email' => null,
            'updated_at'   => null,
            'vapid_key'    => $vapidKey,
        ];
    }
}
