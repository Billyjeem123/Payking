<?php

namespace Tests\Feature;

use App\Events\UserVerifiedForNomba;
use App\Models\Settings;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class DojahTierOneKycProviderCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite' && !Schema::hasTable('kyc')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('email')->unique();
                $table->string('password')->nullable();
                $table->string('phone')->nullable();
                $table->string('kyc_status')->nullable();
                $table->string('account_level')->nullable();
                $table->softDeletes();
                $table->timestamps();
            });

            Schema::create('settings', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->text('value')->nullable();
                $table->timestamps();
            });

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

    public function test_dojah_tier_one_kyc_succeeds_when_preferred_provider_is_safehaven(): void
    {
        Notification::fake();
        Event::fake([UserVerifiedForNomba::class]);

        config(['services.dojah.webhook_secret' => 'test-dojah-webhook-secret']);
        Settings::updateOrCreate(['key' => 'preferred_provider'], ['value' => 'safehaven']);

        $user = User::create([
            'first_name' => 'Ada',
            'last_name' => 'Okafor',
            'email' => 'ada.' . Str::lower(Str::random(6)) . '@payking.test',
            'password' => bcrypt('password'),
            'phone' => '08012345678',
        ]);

        $payload = [
            'verification_status' => 'Completed',
            'verification_type' => 'BVN',
            'reference_id' => 'DOJ-REF-' . Str::random(8),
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
                                'first_name' => 'Ada',
                                'last_name' => 'Okafor',
                                'phone_number1' => '08012345678',
                                'email' => $user->email,
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $rawJson = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $signature = hash_hmac('sha256', $rawJson, 'test-dojah-webhook-secret');

        $response = $this->call(
            'POST',
            '/api/webhook/kyc',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_DOJAH_SIGNATURE' => $signature,
            ],
            $rawJson
        );

        $response->assertStatus(200);
        $this->assertSame('verified', $user->fresh()->kyc_status);
        $this->assertSame('tier_1', $user->fresh()->account_level);
        Event::assertNotDispatched(UserVerifiedForNomba::class);
    }
}
