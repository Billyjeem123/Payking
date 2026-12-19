<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\TransactionLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TransactionLogSensitiveDataRedactionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->group(base_path('routes/admin.php'));
        app('router')->getRoutes()->refreshNameLookups();
        app('router')->getRoutes()->refreshActionLookups();
    }

    private function createUser(): User
    {
        return User::factory()->create([
            'phone' => '080' . random_int(10000000, 99999999),
        ]);
    }

    private function createAdmin(): Admin
    {
        return Admin::create([
            'first_name' => 'Sec',
            'last_name'  => 'Admin',
            'email'      => 'sec-pin-admin-' . uniqid() . '@reoncash.test',
            'password'   => Hash::make('secret123'),
            'role'       => 'super_admin',
            'is_active'  => true,
        ]);
    }

    public function test_create_transaction_and_model_save_never_persist_transaction_pin_or_secrets(): void
    {
        $user = $this->createUser();

        // 1. Bill / service helper path: TransactionLog::create_transaction()
        $created = TransactionLog::create_transaction([
            'user_id'         => $user->id,
            'service_type'    => 'data',
            'amount'          => '1500.00',
            'amount_before'   => '5000.00',
            'amount_after'    => '3500.00',
            'provider'        => 'vtpass',
            'type'            => 'debit',
            'phone'           => '08012345678',
            'transaction_pin' => '0000',
            'pin'             => '1234',
            'cvv'             => '999',
            'nested'          => [
                'transaction_pin' => '4321',
                'plan'            => 'MTN 2GB',
            ],
        ]);

        $rawPayload = (string) DB::table('transaction_logs')
            ->where('id', $created['transaction_id'])
            ->value('payload');

        $this->assertStringNotContainsString('transaction_pin', $rawPayload);
        $this->assertStringNotContainsString('"0000"', $rawPayload);
        $this->assertStringNotContainsString('"4321"', $rawPayload);
        $this->assertStringNotContainsString('"cvv"', $rawPayload);
        $this->assertStringContainsString('08012345678', $rawPayload);
        $this->assertStringContainsString('MTN 2GB', $rawPayload);

        // 2. Direct TransactionLog::create() strips payload.transaction_pin but PRESERVES provider_response (e.g. giftcard/exam PINs)
        $log = TransactionLog::create([
            'user_id'               => $user->id,
            'transaction_reference' => 'PIN-REDACT-' . uniqid(),
            'service_type'          => 'giftcard',
            'category'              => 'giftcard',
            'amount'                => '5000.00',
            'type'                  => 'debit',
            'status'                => 'successful',
            'provider'              => 'reloadly',
            'currency'              => 'NGN',
            'payload'               => [
                'accountNumber'   => '0123456789',
                'bankCode'        => '058',
                'transaction_pin' => '7788',
            ],
            'provider_response'     => [
                'status' => 'ok',
                'pin'    => 'GIFTCARD-PIN-9988',
            ],
        ]);

        $rawRow = DB::table('transaction_logs')->where('id', $log->id)->first();
        $this->assertStringNotContainsString('transaction_pin', (string) $rawRow->payload);
        $this->assertStringNotContainsString('7788', (string) $rawRow->payload);
        $this->assertStringContainsString('0123456789', (string) $rawRow->payload);

        // provider_response MUST remain completely intact
        $this->assertStringContainsString('GIFTCARD-PIN-9988', (string) $rawRow->provider_response);
    }

    public function test_admin_raw_details_masks_legacy_rows_and_scrub_command_cleans_db(): void
    {
        $admin = $this->createAdmin();
        $user  = $this->createUser();

        // Simulate a historical tainted row inserted before our fix (bypassing Eloquent)
        $legacyId = DB::table('transaction_logs')->insertGetId([
            'user_id'               => $user->id,
            'transaction_reference' => 'LEGACY-PIN-' . uniqid(),
            'service_type'          => 'airtime',
            'category'              => 'airtime',
            'amount'                => '1000.00',
            'type'                  => 'debit',
            'status'                => 'successful',
            'provider'              => 'vtpass',
            'currency'              => 'NGN',
            'payload'               => json_encode([
                'phone'           => '08099998888',
                'transaction_pin' => '5566',
            ]),
            'created_at'            => now(),
            'updated_at'            => now(),
        ]);

        // 1. Even before scrubbing, Admin raw-details endpoint MUST NOT expose transaction_pin
        $res = $this->actingAs($admin, 'admin')
            ->getJson(route('admin.transactions.raw-details', $legacyId))
            ->assertOk()
            ->assertJsonPath('payload.phone', '08099998888');

        $this->assertStringNotContainsString('transaction_pin', $res->getContent());
        $this->assertStringNotContainsString('5566', $res->getContent());

        // 2. Running the scrub command permanently removes transaction_pin from the DB row
        $this->artisan('security:scrub-transaction-pins')->assertExitCode(0);

        $scrubbedPayload = (string) DB::table('transaction_logs')->where('id', $legacyId)->value('payload');
        $this->assertStringNotContainsString('transaction_pin', $scrubbedPayload);
        $this->assertStringNotContainsString('5566', $scrubbedPayload);
        $this->assertStringContainsString('08099998888', $scrubbedPayload);
    }
}
