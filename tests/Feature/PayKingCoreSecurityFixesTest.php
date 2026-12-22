<?php

namespace Tests\Feature;

use App\Http\Middleware\AdminAuthentication;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class PayKingCoreSecurityFixesTest extends TestCase
{
    public function test_unauthenticated_api_all_users_route_is_removed(): void
    {
        $response = $this->getJson('/api/all');

        $response->assertStatus(404);
    }

    public function test_vtpass_webhook_fails_closed_when_unconfigured_or_unsigned(): void
    {
        config([
            'services.vtpass.webhook_secret' => '',
            'services.vtpass.webhook_allowed_ips' => [],
        ]);

        $payload = ['type' => 'transaction-update', 'data' => ['requestId' => 'req-123']];

        // Fail closed when no secret/IP allowlist is configured
        $this->postJson('/api/webhook/verify-vtu-bills', $payload)
            ->assertStatus(401);

        // Fail closed when secret is configured but signature is missing or wrong
        config(['services.vtpass.webhook_secret' => 'top-secret-key']);

        $this->postJson('/api/webhook/verify-vtu-bills', $payload)
            ->assertStatus(401);

        $this->withHeaders(['X-VTpass-Signature' => 'invalid-sig'])
            ->postJson('/api/webhook/verify-vtu-bills', $payload)
            ->assertStatus(401);

        // Succeeds with valid HMAC-SHA256 signature
        $raw = json_encode($payload);
        $validSig = hash_hmac('sha256', $raw, 'top-secret-key');

        $this->call(
            'POST',
            '/api/webhook/verify-vtu-bills',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_VTPASS_SIGNATURE' => $validSig,
            ],
            $raw
        )->assertStatus(200);
    }

    public function test_deactivated_admin_is_rejected_by_admin_authentication_middleware(): void
    {
        $inactiveAdmin = new Admin([
            'first_name' => 'Inactive',
            'last_name' => 'Admin',
            'email' => 'inactive@payking.test',
            'role' => 'support',
            'is_active' => false,
        ]);

        Auth::guard('admin')->setUser($inactiveAdmin);

        $request = Request::create('/admin/wallet-overview', 'GET', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
        ]);

        $middleware = new AdminAuthentication();
        $response = $middleware->handle($request, fn () => response()->json(['ok' => true], 200));

        $this->assertSame(403, $response->getStatusCode());
    }

    public function test_admin_without_wallet_fund_permission_cannot_fund_wallet(): void
    {
        $limitedAdmin = new Admin([
            'first_name' => 'Support',
            'last_name' => 'Agent',
            'email' => 'support@payking.test',
            'role' => 'support',
            'is_active' => true,
            'permissions' => json_encode(['view all users']),
        ]);

        Auth::guard('admin')->setUser($limitedAdmin);

        $request = \App\Http\Requests\AdminWalletRequest::create('/admin/admin/fund-wallet', 'POST', [
            'user_id' => 1,
            'amount' => 1000,
            'transaction_type' => 'credit',
            'description' => 'Unauthorized test credit',
        ], [], [], ['HTTP_ACCEPT' => 'application/json']);

        $controller = app(\App\Http\Controllers\v1\Admin\AdminWalletTransactionController::class);
        $response = $controller->fund($request);

        $this->assertSame(403, $response->getStatusCode());
    }

    public function test_crypto_sell_requires_idempotency_key(): void
    {
        $user = new User([
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'user@payking.test',
        ]);
        $user->id = 999;

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/crypto/sell', []);

        $response->assertStatus(400)
            ->assertJsonFragment(['message' => 'The Idempotency-Key header is required.']);
    }
}
