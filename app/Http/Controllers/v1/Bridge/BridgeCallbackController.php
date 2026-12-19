<?php

namespace App\Http\Controllers\v1\Bridge;

use App\Exceptions\BridgeException;
use App\Http\Controllers\Controller;
use App\Services\Bridge\BridgeOperations;
use App\Services\Bridge\BridgeService;
use Illuminate\Http\Request;

/**
 * Browser landing pages for Bridge's hosted terms and KYC redirects. These routes are
 * unauthenticated: the terms callback identifies the customer from the signed token
 * the backend placed in the redirect path when it issued the terms link.
 */
class BridgeCallbackController extends Controller
{
    public function __construct(private BridgeService $bridge, private BridgeOperations $operations)
    {
    }

    /** Final landing page after hosted KYC (or after terms, for clients that submit the signed ID themselves). */
    public function show(Request $request)
    {
        $signedAgreementId = $this->signedAgreementId($request);
        return $this->page($signedAgreementId ? 'terms_accepted' : 'submitted', $signedAgreementId);
    }

    /** Terms accepted: create the Bridge customer and send the browser straight to hosted KYC. */
    public function terms(Request $request, string $token)
    {
        $customer = $this->bridge->customerFromCallbackToken($token);
        if (!$customer) {
            return $this->page('expired');
        }
        if ($customer->status === 'active') {
            return $this->page('complete');
        }
        $signedAgreementId = $this->signedAgreementId($request);
        if (!$customer->provider_id && !$signedAgreementId) {
            return $this->page('expired');
        }
        try {
            // An existing customer only needs a fresh KYC link; otherwise create it from the signed agreement.
            $payload = $customer->provider_id ? [] : ['signed_agreement_id' => $signedAgreementId];
            $key = 'callback-'.substr(hash('sha256', $customer->provider_id ? 'kyc|'.$token : 'terms|'.$signedAgreementId), 0, 40);
            $operation = $this->operations->enqueue($customer, 'onboarding', $key, $payload);
            $this->operations->process($operation->id);
            $operation->refresh();
        } catch (BridgeException $exception) {
            return $this->page($exception->errorCode === 'BRIDGE_OPERATION_PENDING' ? 'processing' : 'failed');
        }
        $kycLink = $operation->result['kyc_link'] ?? null;
        if ($operation->status === 'succeeded' && is_string($kycLink) && str_starts_with($kycLink, 'https://')) {
            return redirect()->away($kycLink)->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
        }
        return $this->page(in_array($operation->status, ['pending', 'processing'], true) ? 'processing' : 'failed');
    }

    private function signedAgreementId(Request $request): ?string
    {
        $id = $request->query('signed_agreement_id');
        return is_string($id) && $id !== '' && strlen($id) <= 255 ? $id : null;
    }

    private function page(string $state, ?string $signedAgreementId = null)
    {
        return response()->view('bridge.callback', ['state' => $state, 'signedAgreementId' => $signedAgreementId])
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
