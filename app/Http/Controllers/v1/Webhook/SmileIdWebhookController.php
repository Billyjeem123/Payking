<?php

namespace App\Http\Controllers\v1\Webhook;

use App\Helpers\KycLogger;
use App\Http\Controllers\Controller;
use App\Models\KYC;
use App\Models\User;
use App\Services\SmileIdService;
use Illuminate\Http\Request;

/**
 * Receives SmileID v3 async verification callbacks for jobs submitted by
 * SmileIdService (callback_url points here).
 *
 * Payload carries {job_id, user_id, status: clear|block|attention|error,
 * id_fields?, image_links?, partner_params?}. We stash the payload on the
 * user's KYC `webhook` blob (visible in existing admin KYC modals) so late
 * results — e.g. jobs that returned `pending` to the frontend — reconcile.
 *
 * TODO: promote clear results to full tier upgrades (tier_2/tier_3 + user
 * fields + notifications) mirroring DojahWebhookController once live payload
 * shapes are confirmed on staging.
 */
class SmileIdWebhookController extends Controller
{
    public function smileidWebhook(Request $request, SmileIdService $smileId)
    {
        $payload = $request->all();
        KycLogger::log('smileid webhook received', $payload);

        $jobId = $payload['job_id'] ?? $payload['jobId'] ?? null;
        $status = strtolower($payload['status'] ?? 'unknown');
        $partnerParams = $payload['partner_params'] ?? $payload['PartnerParams'] ?? [];
        if (is_string($partnerParams)) {
            $partnerParams = json_decode($partnerParams, true) ?: [];
        }

        $email = $partnerParams['app_email'] ?? null;
        $user = $email ? User::where('email', $email)->first() : null;

        if (!$user) {
            KycLogger::log('smileid webhook: user not found, payload stashed without link', [
                'job_id' => $jobId,
                'email' => $email,
            ]);
            return response('User not found', 200);
        }

        $requestType = (string) ($partnerParams['request_type'] ?? '');
        $idType = str_contains($requestType, 'BVN') ? 'BVN'
            : (str_contains($requestType, 'DRIVERS_LICENSE') ? 'DRIVERS_LICENSE' : 'NIN');

        $entity = $smileId->normalizeStatusResult($payload, $idType, '');
        $this->stashWebhookPayload($user, $payload, $entity);

        KycLogger::log('smileid webhook reconciled', [
            'job_id' => $jobId,
            'status' => $status,
            'user_id' => $user->id,
        ]);

        return response('SmileID webhook processed', 200);
    }

    private function stashWebhookPayload(User $user, array $payload, ?array $entity): void
    {
        $existing = json_decode(optional($user->kyc)->webhook, true);
        if (!is_array($existing)) {
            $existing = [];
        }

        $existing['smileid'] = [
            'job_id' => $payload['job_id'] ?? null,
            'status' => $payload['status'] ?? null,
            'entity' => $entity,
            'received_at' => now()->toIso8601String(),
        ];

        KYC::updateOrCreate(
            ['user_id' => $user->id],
            ['webhook' => json_encode($existing)]
        );
    }
}
