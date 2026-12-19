<?php

namespace App\Http\Middleware;

use App\Helpers\Web3Logger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyQuidaxSignature
{
    private const TOLERANCE_SECONDS = 300; // 5-minute replay window

    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.quidax.webhook_secret');
        if ($secret === '') {
            Web3Logger::log('[SECURITY] Quidax webhook secret unconfigured in environment.');
            return response()->json(['status' => 'error', 'message' => 'Webhook secret not configured'], 500);
        }

        $header = (string) $request->header('quidax-signature', '');
        if ($header === '') {
            Web3Logger::log('[SECURITY] Missing quidax-signature header.', ['ip' => $request->ip()]);
            return response()->json(['status' => 'rejected', 'message' => 'Missing signature header'], 401);
        }

        // 1. Split header into sections: t=<timestamp>, s=<signature>
        $sections = explode(',', $header);
        if (count($sections) < 2) {
            Web3Logger::log('[SECURITY] Malformed quidax-signature header structure.', ['ip' => $request->ip()]);
            return response()->json(['status' => 'rejected', 'message' => 'Malformed signature structure'], 401);
        }

        // 2. Extract timestamp (t) and signature (s)
        $timestamp = '';
        $signature = '';

        foreach ($sections as $section) {
            $parts = explode('=', trim($section), 2);
            if (count($parts) === 2) {
                if ($parts[0] === 't') {
                    $timestamp = $parts[1];
                } elseif ($parts[0] === 's' || $parts[0] === 'v1') {
                    $signature = $parts[1];
                }
            }
        }

        if (!ctype_digit($timestamp) || $signature === '') {
            Web3Logger::log('[SECURITY] Invalid timestamp or signature format in header.', ['ip' => $request->ip()]);
            return response()->json(['status' => 'rejected', 'message' => 'Invalid header parameter format'], 401);
        }

        // 3. Replay Protection (Timestamp Tolerance Check)
        if (abs(time() - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            Web3Logger::log('[SECURITY] Quidax Webhook rejected due to timestamp drift / replay attack.', [
                'timestamp' => $timestamp,
                'current'   => time(),
                'ip'        => $request->ip(),
            ]);
            return response()->json(['status' => 'rejected', 'message' => 'Signature timestamp expired'], 401);
        }

        // 4. Construct Payload: `${timestamp}.${requestBody}`
        $rawBody = $request->getContent();
        $payload = "{$timestamp}.{$rawBody}";

        // 5. Compute HMAC SHA256 Signature using Webhook Secret Key
        $createdSignature = hash_hmac('sha256', $payload, $secret);

        // 6. Constant-time string comparison (never log the expected signature)
        if (!hash_equals($createdSignature, $signature)) {
            Web3Logger::log('[SECURITY] Quidax Webhook Signature Mismatch!', [
                'ip' => $request->ip(),
            ]);

            return response()->json(['status' => 'rejected', 'message' => 'Invalid signature'], 401);
        }

        return $next($request);
    }
}
