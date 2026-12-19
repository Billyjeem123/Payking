<?php

namespace App\Http\Controllers\v1\Webhook;

use App\Http\Controllers\Controller;
use App\Models\Bridge\BridgeWebhookEvent;
use App\Services\Bridge\BridgeOperations;
use App\Services\Bridge\BridgeWebhookSignature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class BridgeWebhookController extends Controller
{
    public function store(Request $request, BridgeWebhookSignature $verifier)
    {
        $raw = $request->getContent();
        if (strlen($raw) > 1048576) {
            return response()->json(['status' => false], 413);
        }
        if (!$verifier->valid($raw, (string) $request->header('X-Webhook-Signature'), (string) config('bridge.webhook_public_key'),
            (int) floor(microtime(true) * 1000), (int) config('bridge.webhook_tolerance_seconds'))) {
            return response()->json(['status' => false, 'error_code' => 'INVALID_BRIDGE_SIGNATURE'], 400);
        }
        try {
            $payload = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            return response()->json(['status' => false, 'error_code' => 'INVALID_JSON'], 400);
        }
        if (!is_array($payload)) {
            return response()->json(['status' => false], 400);
        }
        Validator::make($payload, ['event_id' => 'required|string|max:191', 'event_category' => 'required|string|max:100',
            'event_type' => 'required|string|max:150', 'event_object' => 'required|array'])->validate();
        $event = BridgeWebhookEvent::firstOrCreate(['environment' => config('bridge.environment'), 'event_id' => $payload['event_id']],
            ['category' => $payload['event_category'], 'payload' => $payload]);
        if (BridgeOperations::canonical($event->payload) !== BridgeOperations::canonical($payload)) {
            return response()->json(['status' => false, 'error_code' => 'EVENT_ID_CONFLICT'], 409);
        }
        // The durable inbox is drained by bridge:process. Acknowledge only after persistence.
        return response()->json(['received' => true]);
    }
}
