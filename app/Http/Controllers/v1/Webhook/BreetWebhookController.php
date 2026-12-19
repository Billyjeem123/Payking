<?php

namespace App\Http\Controllers\v1\Webhook;

use App\Helpers\CryptoToCash;
use App\Http\Controllers\Controller;
use App\Services\BreetWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BreetWebhookController extends Controller
{
    public function __construct(private BreetWebhookService $webhookService)
    {
    }

    public function handleBreetWebhook(Request $request): JsonResponse
    {
        // 1. Authenticate BEFORE parsing or persisting anything
        if (!self::verifyWebhookRequest($request)) {
            CryptoToCash::error('Breet Webhook Unauthorized', [
                'ip' => $request->ip(),
            ]);

            return response()->json(['error' => 'unauthorized'], 401);
        }

        $rawPayload = $request->getContent();
        $payload    = json_decode($rawPayload, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($payload)) {
            CryptoToCash::error('Breet Webhook Invalid JSON Payload', [
                'ip'    => $request->ip(),
                'error' => json_last_error_msg(),
            ]);

            return response()->json(['error' => 'invalid_json'], 400);
        }

        if (empty($payload['event'])) {
            return response()->json(['error' => 'missing_event'], 400);
        }

        // Breet sends {"event": "webhook.verification"} (no id field) when registering/verifying the webhook URL
        if ($payload['event'] === 'webhook.verification') {
            CryptoToCash::log('Breet Webhook Verification Succeeded', [
                'ip' => $request->ip(),
            ]);

            return response()->json(['status' => 'verified'], 200);
        }

        return $this->webhookService->dispatchAndHandle($payload);
    }

    /**
     * Verify Breet webhook authenticity using IP allowlist + constant-time secret header comparison.
     */
    public static function verifyWebhookRequest(Request $request): bool
    {
        // 1. IP Whitelisting check (when enabled)
        if (config('services.breet.webhook_verify_ip', true)) {
            $allowedIps = (array) config('services.breet.webhook_allowed_ips', []);
            $clientIp   = (string) $request->ip();

            if (empty($allowedIps) || !in_array($clientIp, $allowedIps, true)) {
                return false;
            }
        }

        // 2. Webhook secret header check (fail-closed if unconfigured)
        $configuredSecret = (string) config('services.breet.webhook_secret', '');
        $providedSecret   = (string) $request->header('x-webhook-secret', '');

        if ($configuredSecret === '' || $providedSecret === '') {
            return false;
        }

        return hash_equals($configuredSecret, $providedSecret);
    }
}
