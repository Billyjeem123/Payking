<?php

namespace Tests\Feature;

use App\Events\UserVerifiedForNomba;
use App\Models\Kyc;
use App\Models\Settings;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class DojahWebhookSignatureTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            if (!Schema::hasTable('users')) {
                Schema::create('users', function (Blueprint $table) {
                    $table->id();
                    $table->string('first_name')->nullable();
                    $table->string('last_name')->nullable();
                    $table->string('email')->unique();
                    $table->string('password')->nullable();
                    $table->string('phone')->nullable();
                    $table->string('kyc_status')->default('unverified');
                    $table->string('account_level')->default('tier_0');
                    $table->softDeletes();
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('settings')) {
                Schema::create('settings', function (Blueprint $table) {
                    $table->id();
                    $table->string('key')->unique();
                    $table->text('value')->nullable();
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('kyc')) {
                Schema::create('kyc', function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('user_id');
                    $table->string('tier')->nullable();
                    $table->string('status')->nullable();
                    $table->text('webhook')->nullable();
                    $table->string('bv_customer_id')->nullable();
                    $table->boolean('bv_is_available')->nullable();
                    $table->string('bv_number')->nullable();
                    $table->string('bv_first_name')->nullable();
                    $table->string('bv_last_name')->nullable();
                    $table->string('bv_middle_name')->nullable();
                    $table->string('bv_gender')->nullable();
                    $table->string('bv_dob')->nullable();
                    $table->string('bv_phone_1')->nullable();
                    $table->string('bv_phone_2')->nullable();
                    $table->string('bv_email')->nullable();
                    $table->string('bv_enrollment_bank')->nullable();
                    $table->string('bv_lga_of_origin')->nullable();
                    $table->string('bv_state_of_origin')->nullable();
                    $table->string('bv_lga_of_residence')->nullable();
                    $table->string('bv_state_of_residence')->nullable();
                    $table->string('bv_residential_address')->nullable();
                    $table->string('bv_marital_status')->nullable();
                    $table->string('bv_nationality')->nullable();
                    $table->string('bv_watch_listed')->nullable();
                    $table->string('bv_image_url')->nullable();
                    $table->string('selfie_image')->nullable();
                    $table->string('match_score')->nullable();
                    $table->string('liveness_score')->nullable();
                    $table->string('reference_id')->nullable();
                    $table->string('verification_type')->nullable();
                    $table->string('verification_mode')->nullable();
                    $table->string('ip_address')->nullable();
                    $table->string('isp')->nullable();
                    $table->string('city')->nullable();
                    $table->string('region')->nullable();
                    $table->string('user_latitude')->nullable();
                    $table->string('user_longitude')->nullable();
                    $table->timestamps();
                });
            }
        }
    }

    private function buildTierOnePayload(User $user): array
    {
        return [
            'verification_status' => 'Completed',
            'verification_type' => 'BVN',
            'reference_id' => 'DOJ-SIG-' . Str::random(8),
            'metadata' => [
                'user_id' => $user->id,
                'email' => $user->email,
                'tier' => 'Tier 1',
            ],
            'data' => [
                'government_data' => [
                    'data' => [
                        'bvn' => [
                            'entity' => [
                                'bvn' => '22233344455',
                                'first_name' => 'Tunde',
                                'last_name' => 'Bakare',
                                'phone_number1' => '08011112222',
                                'email' => $user->email,
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    public function test_verify_dojah_signature_fails_closed_when_unsigned_unconfigured_or_tampered(): void
    {
        $rawJson = json_encode(['verification_status' => 'Completed', 'reference_id' => 'DOJ-1'], JSON_UNESCAPED_SLASHES);

        // 1. Fail closed when DOJAH_WEBHOOK_SECRET is empty/unconfigured
        config(['services.dojah.webhook_secret' => '']);
        $unsignedReq = \Illuminate\Http\Request::create('/api/webhook/kyc', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], $rawJson);
        $this->assertFalse(\App\Http\Controllers\v1\Webhook\DojahWebhookController::verifyDojahSignature($unsignedReq));

        // 2. Fail closed when secret is configured but X-Dojah-Signature header is missing
        config(['services.dojah.webhook_secret' => 'dojah-top-secret']);
        $this->assertFalse(\App\Http\Controllers\v1\Webhook\DojahWebhookController::verifyDojahSignature($unsignedReq));

        // 3. Fail closed when X-Dojah-Signature is forged with wrong key
        $forgedSig = hash_hmac('sha256', $rawJson, 'attacker-secret');
        $forgedReq = \Illuminate\Http\Request::create('/api/webhook/kyc', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_DOJAH_SIGNATURE' => $forgedSig,
        ], $rawJson);
        $this->assertFalse(\App\Http\Controllers\v1\Webhook\DojahWebhookController::verifyDojahSignature($forgedReq));

        // 4. Fail closed when body is tampered after signing
        $validSig = hash_hmac('sha256', $rawJson, 'dojah-top-secret');
        $tamperedRaw = json_encode(['verification_status' => 'Completed', 'reference_id' => 'DOJ-TAMPERED'], JSON_UNESCAPED_SLASHES);
        $tamperedReq = \Illuminate\Http\Request::create('/api/webhook/kyc', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_DOJAH_SIGNATURE' => $validSig,
        ], $tamperedRaw);
        $this->assertFalse(\App\Http\Controllers\v1\Webhook\DojahWebhookController::verifyDojahSignature($tamperedReq));

        // 5. Passes with valid HMAC-SHA256 over raw body
        $validReq = \Illuminate\Http\Request::create('/api/webhook/kyc', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_DOJAH_SIGNATURE' => $validSig,
        ], $rawJson);
        $this->assertTrue(\App\Http\Controllers\v1\Webhook\DojahWebhookController::verifyDojahSignature($validReq));
    }

    public function test_dojah_webhook_processes_tier_one_kyc_with_valid_hmac_sha256_signature(): void
    {
        Notification::fake();
        Event::fake([UserVerifiedForNomba::class]);
        Settings::updateOrCreate(['key' => 'preferred_provider'], ['value' => 'safehaven']);
        config(['services.dojah.webhook_secret' => 'dojah-live-webhook-secret']);

        $user = User::create([
            'first_name' => 'Zainab',
            'last_name' => 'Musa',
            'email' => 'zainab.' . Str::lower(Str::random(6)) . '@payking.test',
            'password' => bcrypt('password'),
            'phone' => '08033334444',
            'kyc_status' => 'unverified',
            'account_level' => 'tier_0',
        ]);

        $payload = $this->buildTierOnePayload($user);
        $rawJson = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $validSignature = hash_hmac('sha256', $rawJson, 'dojah-live-webhook-secret');

        $response = $this->call(
            'POST',
            '/api/webhook/kyc',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_DOJAH_SIGNATURE' => $validSignature,
            ],
            $rawJson
        );

        $response->assertStatus(200);
        $user->refresh();
        $this->assertSame('verified', $user->kyc_status);
        $this->assertSame('tier_1', $user->account_level);
        $this->assertTrue(Kyc::where('user_id', $user->id)->where('status', 'approved')->exists());
    }
}
