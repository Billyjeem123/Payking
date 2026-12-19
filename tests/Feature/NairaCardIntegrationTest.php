<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\CardTransaction;
use App\Models\DeliveryFee;
use App\Models\Kyc;
use App\Models\NairaCard;
use App\Models\Settings;
use App\Models\TransactionFee;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NairaCardIntegrationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.strollwallet.base_url', 'https://strowallet.com/api');
        Config::set('services.strollwallet.public_key', 'test_pub_key_123');
        Config::set('services.strollwallet.secret', 'test_sec_key_123');
        Config::set('services.strollwallet.mode', 'sandbox');
        Config::set('services.strollwallet.naira_card_provider', 'black');
    }

    private function createTier3UserWithWallet(float $balance = 50000.0): array
    {
        $user = User::factory()->create([
            'account_level' => 'tier_3',
            'phone'         => '080' . random_int(10000000, 99999999),
        ]);

        Kyc::create([
            'user_id'            => $user->id,
            'verification_type'  => 'NG-NIN-SLIP',
            'verification_value' => '12345678901',
            'dob'                => '1995-05-20',
            'address'            => '12 Ring Road, Ibadan',
            'status'             => 'approved',
        ]);

        $wallet = Wallet::create([
            'user_id' => $user->id,
            'amount'  => $balance,
        ]);

        return [$user, $wallet];
    }

    public function test_create_physical_naira_card_sends_provider_charges_fee_plus_delivery_and_logs_successful(): void
    {
        [$user, $wallet] = $this->createTier3UserWithWallet(20000.00);

        TransactionFee::updateOrCreate(
            ['type' => 'physical_card'],
            ['provider' => 'Strowallet', 'min' => 500, 'max' => 10000, 'fee' => 3000]
        );
        DeliveryFee::updateOrCreate(
            ['state' => 'Oyo'],
            ['amount' => 1500]
        );

        Http::fake([
            'https://strowallet.com/api/naira_carduser/*' => Http::response([
                'success' => true,
                'message' => 'Naira Card User created successfully.',
                'data'    => ['customer_id' => 'CUST_TEST_001'],
            ], 200),
            'https://strowallet.com/api/naira_createcard/*' => Http::response([
                'success' => true,
                'message' => 'Naira card created successfully.',
                'data'    => [
                    'card_id'     => 'CARD_TEST_001',
                    'brand'       => 'Verve',
                    'type'        => 'physical',
                    'maskedPan'   => '506100*********1234',
                    'expiryMonth' => '06',
                    'expiryYear'  => '2029',
                    'status'      => 'active',
                ],
            ], 200),
        ]);

        Sanctum::actingAs($user);

        $response = $this->withHeaders([
            'Idempotency-Key' => 'ncard-create-' . uniqid(),
        ])->postJson('/api/cards/create/naira-card', [
            'type'   => 'physical',
            'brand'  => 'Verve',
            'number' => '5061001234567891234',
            'address' => [
                'state'            => 'Oyo',
                'city'             => 'Ibadan',
                'address'          => '12 Ring Road',
                'house_no'         => '12',
                'nearest_bus_stop' => 'Challenge',
                'postcode'         => '200252',
                'phone'            => '08012345678',
            ],
        ]);

        $response->assertOk()->assertJsonPath('success', true);

        // Verify Strowallet received required provider=black and mapped state=oy
        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/naira_carduser/')
                && $request['provider'] === 'black'
                && $request['state'] === 'oy'
                && $request['dob'] === '1995/05/20';
        });

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/naira_createcard/')
                && $request['provider'] === 'black'
                && $request['customerId'] === 'CUST_TEST_001'
                && $request['type'] === 'physical';
        });

        // Wallet debited issuance fee (3000) + Oyo delivery fee (1500) = 4500
        $this->assertEquals(15500.00, (float) $wallet->fresh()->amount);

        // TransactionLog recorded with status = 'successful' and user_id
        $log = TransactionLog::where('user_id', $user->id)
            ->where('service_type', 'create_naira_card')
            ->latest()
            ->first();
        $this->assertNotNull($log);
        $this->assertEquals('successful', $log->status);
        $this->assertEquals(4500.00, (float) $log->amount);

        // NairaCard saved with hidden sensitive fields
        $card = NairaCard::where('user_id', $user->id)->first();
        $this->assertNotNull($card);
        $this->assertEquals('CARD_TEST_001', $card->card_id);
        $this->assertTrue($card->isActive());
        $this->assertArrayNotHasKey('nin', $card->toArray());
        $this->assertArrayNotHasKey('number', $card->toArray());
    }

    public function test_create_naira_card_refunds_on_4xx_rejection_and_does_not_refund_on_5xx(): void
    {
        [$user, $wallet] = $this->createTier3UserWithWallet(10000.00);

        TransactionFee::updateOrCreate(
            ['type' => 'virtual_card'],
            ['provider' => 'Strowallet', 'min' => 500, 'max' => 10000, 'fee' => 2000]
        );

        NairaCard::create([
            'user_id'     => $user->id,
            'firstname'   => $user->first_name,
            'lastname'    => $user->last_name,
            'email'       => $user->email,
            'phone'       => $user->phone,
            'nin'         => '12345678901',
            'dob'         => '1995-05-20',
            'name'        => $user->username ?: $user->email,
            'customer_id' => 'CUST_EXISTING_4XX',
            'status'      => 'created_user',
        ]);

        // Sequence: 1st call returns confirmed 400 (refund), 2nd call returns ambiguous 502 (no blind refund)
        Http::fake([
            'https://strowallet.com/api/naira_createcard/*' => Http::sequence()
                ->push(['success' => false, 'message' => 'Invalid card brand'], 400)
                ->push(['success' => false, 'message' => 'Bad Gateway'], 502),
        ]);

        Sanctum::actingAs($user);

        $res4xx = $this->withHeaders([
            'Idempotency-Key' => 'ncard-4xx-' . uniqid(),
        ])->postJson('/api/cards/create/naira-card', [
            'type'  => 'virtual',
            'brand' => 'Verve',
        ]);

        $res4xx->assertStatus(400);
        $this->assertEquals(10000.00, (float) $wallet->fresh()->amount);

        $res5xx = $this->withHeaders([
            'Idempotency-Key' => 'ncard-5xx-' . uniqid(),
        ])->postJson('/api/cards/create/naira-card', [
            'type'  => 'virtual',
            'brand' => 'Verve',
        ]);

        $res5xx->assertStatus(400);
        $this->assertEquals(8000.00, (float) $wallet->fresh()->amount);

        $pendingLog = TransactionLog::where('user_id', $user->id)
            ->where('service_type', 'create_naira_card')
            ->latest('id')
            ->first();
        $this->assertEquals('processing', $pendingLog->status);
    }

    public function test_reset_pin_dispute_idor_protection_and_delivery_address_update(): void
    {
        [$userA] = $this->createTier3UserWithWallet(5000.00);
        [$userB] = $this->createTier3UserWithWallet(5000.00);

        $cardA = NairaCard::create([
            'user_id'     => $userA->id,
            'firstname'   => $userA->first_name,
            'lastname'    => $userA->last_name,
            'email'       => $userA->email,
            'phone'       => $userA->phone,
            'nin'         => '12345678901',
            'dob'         => '1995-05-20',
            'name'        => $userA->username ?: $userA->email,
            'customer_id' => 'CUST_A',
            'card_id'     => 'CARD_A_001',
            'type'        => 'physical',
            'brand'       => 'Verve',
            'status'      => 'active',
        ]);

        $userBTx = CardTransaction::create([
            'user_id'        => $userB->id,
            'card_id'        => 'CARD_B_001',
            'transaction_id' => 'TX_USER_B_' . uniqid(),
            'amount'         => 1000,
            'fee'            => 20,
            'total_amount'   => 1020,
            'status'         => 'completed',
        ]);

        $userATx = CardTransaction::create([
            'user_id'        => $userA->id,
            'card_id'        => 'CARD_A_001',
            'transaction_id' => 'TX_USER_A_' . uniqid(),
            'amount'         => 1500,
            'fee'            => 20,
            'total_amount'   => 1520,
            'status'         => 'completed',
        ]);

        Http::fake([
            'https://strowallet.com/api/naira_resetPin/*' => Http::response([
                'success' => true,
                'message' => 'Card pin updated successfully',
            ], 200),
            'https://strowallet.com/api/naira_CreateDispute/*' => Http::response([
                'success'    => true,
                'message'    => 'Dispute created and submitted successfully.',
                'dispute_id' => 'DISP_999888',
            ], 200),
        ]);

        Sanctum::actingAs($userA);

        // 1. Reset PIN sends required provider
        $pinRes = $this->postJson('/api/cards/reset-pin', ['new_pin' => '4321']);
        $pinRes->assertOk()->assertJsonPath('message', 'PIN reset successfully');
        Http::assertSent(fn ($req) => str_contains($req->url(), '/naira_resetPin/') && $req['provider'] === 'black');

        // 2. IDOR protection: User A cannot dispute User B's transaction
        $idorRes = $this->postJson('/api/cards/create-dispute', [
            'reason'         => 'fraudulent',
            'explanation'    => 'Unauthorized charge on another user transaction',
            'transaction_id' => $userBTx->transaction_id,
        ]);
        $idorRes->assertStatus(403);

        // 3. Legitimate dispute returns top-level dispute_id
        $disputeRes = $this->postJson('/api/cards/create-dispute', [
            'reason'         => 'duplicate',
            'explanation'    => 'Charged twice at the same POS terminal',
            'transaction_id' => $userATx->transaction_id,
        ]);
        $disputeRes->assertOk()->assertJsonPath('dispute_id', 'DISP_999888');

        // 4. Delivery update maps address fields onto naira_cards cleanly
        $deliveryRes = $this->postJson('/api/cards/delivery', [
            'address' => [
                'address'          => '45 Admiralty Way',
                'city'             => 'Lekki',
                'state'            => 'Lagos',
                'house_no'         => '45B',
                'nearest_bus_stop' => 'Lekki Phase 1 Gate',
                'postcode'         => '106104',
                'phone'            => '08099998888',
            ],
        ]);
        $deliveryRes->assertOk()->assertJsonPath('status', 'success');

        $cardA->refresh();
        $this->assertEquals('45 Admiralty Way', $cardA->line);
        $this->assertEquals('Lekki', $cardA->city);
        $this->assertEquals('Lagos', $cardA->state);
        $this->assertEquals('45B', $cardA->house_no);
    }

    public function test_unified_strowallet_webhook_handles_auth_holds_balance_settlement_replay_and_refund(): void
    {
        [$user, $wallet] = $this->createTier3UserWithWallet(5000.00);

        $cardId = 'CARD_WH_' . uniqid();
        NairaCard::create([
            'user_id'     => $user->id,
            'firstname'   => $user->first_name,
            'lastname'    => $user->last_name,
            'email'       => $user->email,
            'phone'       => $user->phone,
            'nin'         => '12345678901',
            'dob'         => '1995-05-20',
            'name'        => $user->username ?: $user->email,
            'customer_id' => 'CUST_WH',
            'card_id'     => $cardId,
            'type'        => 'physical',
            'brand'       => 'AfriGo',
            'status'      => 'active',
        ]);

        // 1. Authorization #1 for 4000 -> APPROVED (available drops to 1000)
        $auth1 = $this->postJson('/api/webhook/virtual-card', [
            'authorization.request' => 'AUTH_1_' . uniqid(),
            'card_Id'               => $cardId,
            'merchantAmount'        => 4000,
            'currency'              => 'NGN',
            'channel'               => 'pos',
            'type'                  => 'purchase',
            'merchant'              => ['name' => 'SHOPRITE', 'merchantId' => 'M1'],
        ]);
        $auth1->assertOk()->assertExactJson(['APPROVE' => 'YES']);

        // 2. Balance inquiry webhook reflects active hold (5000 - 4000 = 1000)
        $balRes = $this->postJson('/api/webhook/virtual-card', [
            'card.balance' => 'BAL_' . uniqid(),
            'card_Id'      => $cardId,
            'date'         => now()->toIso8601String(),
        ]);
        $balRes->assertOk()->assertExactJson(['balance' => 1000]);

        // 3. Concurrent Authorization #2 for 2000 -> DECLINED (only 1000 available after hold!)
        $auth2 = $this->postJson('/api/webhook/virtual-card', [
            'authorization.request' => 'AUTH_2_' . uniqid(),
            'card_Id'               => $cardId,
            'merchantAmount'        => 2000,
            'currency'              => 'NGN',
            'channel'               => 'pos',
            'type'                  => 'purchase',
        ]);
        $auth2->assertOk()->assertJsonPath('APPROVE', 'NO');

        // 4. Settlement (transaction.created) for 4000 + 50 fee = 4050 -> wallet becomes 950
        $txId = 'SETTLED_TX_' . uniqid();
        $settlePayload = [
            'transaction.created' => $txId,
            'card_Id'             => $cardId,
            'merchantAmount'      => 4000,
            'fee'                 => 50,
            'currency'            => 'NGN',
            'channel'             => 'pos',
            'type'                => 'purchase',
            'merchant'            => ['name' => 'SHOPRITE', 'merchantId' => 'M1'],
        ];
        $this->postJson('/api/webhook/virtual-card', $settlePayload)->assertOk()->assertJsonPath('success', true);
        $this->assertEquals(950.00, (float) $wallet->fresh()->amount);

        // 5. Replay same transaction.created -> MUST NOT double-debit wallet!
        $this->postJson('/api/webhook/virtual-card', $settlePayload)->assertOk()->assertJsonPath('success', true);
        $this->assertEquals(950.00, (float) $wallet->fresh()->amount);

        // 6. Forged refund for non-existent transaction_id -> MUST be rejected (wallet stays 950)
        $this->postJson('/api/webhook/virtual-card', [
            'transaction.refund' => 'FAKE_NONEXISTENT_TX',
            'card_Id'            => $cardId,
            'merchantAmount'     => 100000,
            'fee'                => 0,
        ])->assertOk()->assertJsonPath('success', false);
        $this->assertEquals(950.00, (float) $wallet->fresh()->amount);

        // 7. Legitimate refund for settled $txId -> succeeds without UNIQUE collision, restores 4050 -> wallet 5000
        $refundPayload = [
            'transaction.refund' => $txId,
            'card_Id'            => $cardId,
            'merchantAmount'     => 4000,
            'fee'                => 50,
            'currency'           => 'NGN',
        ];
        $this->postJson('/api/webhook/virtual-card', $refundPayload)->assertOk()->assertJsonPath('success', true);
        $this->assertEquals(5000.00, (float) $wallet->fresh()->amount);

        // 8. Replay same refund -> MUST NOT double-credit!
        $this->postJson('/api/webhook/virtual-card', $refundPayload)->assertOk()->assertJsonPath('success', true);
        $this->assertEquals(5000.00, (float) $wallet->fresh()->amount);

        // 9. Verify TransactionLog entries exist for both spend & refund
        $this->assertTrue(TransactionLog::where('transaction_reference', 'NCARD-' . $txId)->exists());
        $this->assertTrue(TransactionLog::where('transaction_reference', 'NCARD-REFUND-' . $txId)->exists());
    }

    public function test_admin_can_configure_naira_card_platform_fee_and_delivery_fees(): void
    {
        Route::middleware('web')->group(base_path('routes/admin.php'));
        app('router')->getRoutes()->refreshNameLookups();
        app('router')->getRoutes()->refreshActionLookups();

        $admin = Admin::create([
            'first_name' => 'Card',
            'last_name'  => 'Admin',
            'email'      => 'card-admin-' . uniqid() . '@reoncash.test',
            'password'   => Hash::make('secret123'),
            'role'       => 'super_admin',
            'is_active'  => true,
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('naira-cards.settings'))
            ->assertOk();

        $this->actingAs($admin, 'admin')
            ->get(route('naira-cards.transactions'))
            ->assertOk()
            ->assertSee('Naira Card Transactions');

        $this->actingAs($admin, 'admin')
            ->post(route('naira-cards.settings.update'), [
                'physical_card_fee'   => 3500,
                'virtual_card_fee'    => 1500,
                'platform_fee'        => 100,
                'platform_fee_type'   => 'flat',
                'naira_card_provider' => 'white',
            ])
            ->assertRedirect(route('naira-cards.settings'));

        $this->assertEquals('100', Settings::get('naira_card_platform_fee'));
        $this->assertEquals('flat', Settings::get('naira_card_platform_fee_type'));
        $this->assertEquals('white', Settings::get('naira_card_provider'));
        $this->assertEquals(3500.0, (float) TransactionFee::where('type', 'physical_card')->value('fee'));

        // Verify platform spend fee (₦100) is applied on top of Strowallet fee (₦50) during settlement
        [$user, $wallet] = $this->createTier3UserWithWallet(5000.00);
        $cardId = 'CARD_FEE_' . uniqid();
        NairaCard::create([
            'user_id'     => $user->id,
            'firstname'   => $user->first_name,
            'lastname'    => $user->last_name,
            'email'       => $user->email,
            'phone'       => $user->phone,
            'nin'         => '12345678901',
            'dob'         => '1995-05-20',
            'name'        => $user->username ?: $user->email,
            'customer_id' => 'CUST_FEE',
            'card_id'     => $cardId,
            'type'        => 'physical',
            'brand'       => 'Verve',
            'status'      => 'active',
        ]);

        $this->postJson('/api/webhook/virtual-card', [
            'transaction.created' => 'TX_FEE_' . uniqid(),
            'card_Id'             => $cardId,
            'merchantAmount'      => 1000,
            'fee'                 => 50,
            'currency'            => 'NGN',
            'channel'             => 'pos',
            'type'                => 'purchase',
        ])->assertOk()->assertJsonPath('success', true);

        // 5000 - (1000 + 50 provider fee + 100 platform fee) = 3850
        $this->assertEquals(3850.00, (float) $wallet->fresh()->amount);
    }

    public function test_create_naira_card_reads_nin_from_kyc_document_number_fallback(): void
    {
        [$user] = $this->createTier3UserWithWallet(20000.00);

        // Simulate real Strowallet/Dojah Tier 3 user whose NIN is in kyc.document_number (nin & verification_value are null)
        Kyc::where('user_id', $user->id)->update([
            'nin'                => null,
            'verification_value' => null,
            'document_type'      => 'national',
            'document_number'    => '98765432109',
        ]);

        TransactionFee::updateOrCreate(
            ['type' => 'virtual_card'],
            ['provider' => 'Strowallet', 'min' => 0, 'max' => 10000, 'fee' => 1000]
        );

        Http::fake([
            'https://strowallet.com/api/naira_carduser/*' => Http::response([
                'success' => true,
                'message' => 'Naira Card User created successfully.',
                'data'    => ['customer_id' => 'CUST_DOCNUM_001'],
            ], 200),
            'https://strowallet.com/api/naira_createcard/*' => Http::response([
                'success' => true,
                'message' => 'Naira card created successfully.',
                'data'    => [
                    'card_id'     => 'CARD_DOCNUM_001',
                    'brand'       => 'Verve',
                    'type'        => 'virtual',
                    'maskedPan'   => '506100*********9999',
                    'expiryMonth' => '06',
                    'expiryYear'  => '2029',
                    'status'      => 'active',
                ],
            ], 200),
        ]);

        Sanctum::actingAs($user);

        $this->withHeaders(['Idempotency-Key' => 'ncard-docnum-' . uniqid()])
            ->postJson('/api/cards/create/naira-card', [
                'type'  => 'virtual',
                'brand' => 'Verve',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'naira_carduser')
                && ($request['nin'] ?? null) === '98765432109';
        });
    }
}
