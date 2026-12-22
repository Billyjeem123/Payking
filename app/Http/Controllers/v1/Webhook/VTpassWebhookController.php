<?php

namespace App\Http\Controllers\v1\Webhook;

use App\Helpers\BillLogger;
use App\Http\Controllers\Controller;
use App\Services\VTpassWebhookService;
use Illuminate\Http\Request;

class VTpassWebhookController extends Controller
{
    protected $webhookService;

    public function __construct(VTpassWebhookService $webhookService)
    {
        $this->webhookService = $webhookService;
    }

    public function processVtPassWebHook(Request $request)
    {
        if (!$this->verifyVtpassRequest($request)) {
            BillLogger::error('VTpass Webhook Unauthorized', [
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return response()->json(['response' => 'unauthorized'], 401);
        }

        try {
            $rawPayload = $request->getContent();

            BillLogger::log('VTpass Webhook Received (Raw)', [
                'raw_payload' => $rawPayload,
                'all_data' => $request->all(),
            ]);

            $validatedData = json_decode($rawPayload, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \Exception('Invalid JSON payload: ' . json_last_error_msg());
            }

            if (!isset($validatedData['type'])) {
                throw new \Exception('Missing required field: type');
            }

            BillLogger::log('VTpass Webhook Decoded', [
                'payload' => $validatedData,
            ]);

            if ($validatedData['type'] === 'transaction-update') {
                if (!isset($validatedData['data'])) {
                    throw new \Exception('Missing required field: data');
                }
                $this->webhookService->handleTransactionUpdate($validatedData['data']);
            }

            return response()->json(['response' => 'success'], 200);
        } catch (\Exception $e) {
            BillLogger::error('VTpass Webhook Error', [
                'error' => $e->getMessage(),
                'raw_payload' => $request->getContent(),
                'all_data' => $request->all(),
            ]);

            return response()->json(['response' => 'success'], 200);
        }
    }

    /**
     * Fail-closed webhook authentication: requires a valid configured secret/HMAC
     * signature or an explicitly allowlisted source IP.
     */
    private function verifyVtpassRequest(Request $request): bool
    {
        $secret = trim((string) config('services.vtpass.webhook_secret', ''));
        $allowedIps = (array) config('services.vtpass.webhook_allowed_ips', []);

        if ($secret === '' && empty($allowedIps)) {
            return false;
        }

        if ($secret !== '') {
            $providedSignature = trim((string) (
                $request->header('X-VTpass-Signature')
                ?? $request->header('X-Webhook-Secret')
                ?? ''
            ));

            if ($providedSignature === '') {
                return false;
            }

            $expectedHmac = hash_hmac('sha256', (string) $request->getContent(), $secret);
            if (!hash_equals($expectedHmac, $providedSignature) && !hash_equals($secret, $providedSignature)) {
                return false;
            }
        }

        if (!empty($allowedIps) && !in_array($request->ip(), $allowedIps, true)) {
            return false;
        }

        return true;
    }
}
