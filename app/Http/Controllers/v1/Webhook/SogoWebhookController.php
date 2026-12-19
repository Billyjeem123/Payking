<?php


namespace App\Http\Controllers\v1\Webhook;

use App\Helpers\Utility;
use App\Http\Controllers\Controller;
use App\Services\SogoWebhookService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class SogoWebhookController extends Controller
{
    protected SogoWebhookService $webhookService;

    public function __construct(SogoWebhookService $webhookService)
    {
        $this->webhookService = $webhookService;
    }

    public function handleSogoWebhook(Request $request)
    {
        $rawPayload = $request->getContent();
        $payload    = json_decode($rawPayload, true);

        try {
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \Exception('Invalid JSON payload: ' . json_last_error_msg());
            }

            if (!isset($payload['event'])) {
                throw new \Exception('Missing required field: event');
            }

            // Log incoming request using dynamic routing
            $this->log(
                $payload['event'],
                'Sogo Webhook Received',
                ['payload' => $payload]
            );

            // Dispatch to service layer
            $this->webhookService->dispatchAndHandle($payload);

            return response()->json(['response' => 'success'], 200);

        } catch (\Throwable $e) {
            $eventType = $payload['event'] ?? 'sogo_webhook_error';

            // Corrected instance method call
            $this->log($eventType, 'Sogo Webhook Error', [
                'error'   => Utility::getExceptionDetails($e),
                'payload' => $payload ?? $rawPayload,
            ]);

            // Always return 200 to acknowledge webhook receipt and prevent provider retries
            return response()->json(['response' => 'success'], 200);
        }
    }

    /**
     * Dynamically resolve logger based on payload type/event
     */
    private function log(string $type, string $message, array $context = []): void
    {
        $payloadType = $context['payload']['data']['type']['value']
            ?? $context['payload']['data']['type']
            ?? $context['type']['value']
            ?? $context['type']
            ?? '';

        # 1. Route crypto-related logs
        $isCrypto = str_contains($type, 'crypto') || str_contains($payloadType, 'crypto');

        # 2. Route gift card-related logs
        $isGiftCard = str_contains($type, 'gift_card')
            || str_contains($type, 'giftcard')
            || str_contains($payloadType, 'gift_card')
            || str_contains($payloadType, 'giftcard');

        if ($isCrypto) {
            \App\Helpers\CryptoToCash::log($message, $context);
        } elseif ($isGiftCard) {
            \App\Helpers\GiftCardLogger::log($message, $context);
        } else {
            \App\Helpers\BillLogger::log($message, $context);
        }
    }
}
