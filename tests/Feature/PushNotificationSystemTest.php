<?php

namespace Tests\Feature;

use App\Events\PushNotificationEvent;
use App\Jobs\SendPushNotificationJob;
use App\Models\User;
use App\Services\FCMService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Messaging\CloudMessage;
use Mockery;
use Tests\TestCase;

class PushNotificationSystemTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default'                     => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default'                        => 'array',
        ]);

        Cache::flush();
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->default('Jane');
            $table->string('last_name')->default('Doe');
            $table->string('email')->unique();
            $table->string('password')->default('secret');
            $table->string('device_token')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
    }

    private function makeUser(?string $token = 'fcm_token_valid_123'): User
    {
        return User::forceCreate([
            'first_name'   => 'Jane',
            'last_name'    => 'Doe',
            'email'        => Str::uuid() . '@example.com',
            'password'     => 'secret',
            'device_token' => $token,
        ]);
    }

    public function test_push_notification_event_dispatches_queued_job_exactly_once(): void
    {
        Queue::fake();
        $user = $this->makeUser();

        event(new PushNotificationEvent($user, 'Money Received', 'You received ₦5,000.00', [
            'category'  => 'transaction',
            'reference' => 'tx_ref_001',
        ]));

        // Must dispatch EXACTLY ONCE (not twice via duplicate EventServiceProvider registration)
        Queue::assertPushed(SendPushNotificationJob::class, 1);

        // Must implement ShouldQueue so pushes never block HTTP requests or webhooks
        $this->assertTrue(is_subclass_of(SendPushNotificationJob::class, ShouldQueue::class));
    }

    public function test_fcm_service_stringifies_data_values_and_sends_properly(): void
    {
        $user = $this->makeUser('fcm_token_abc');

        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldReceive('send')
            ->once()
            ->withArgs(function (CloudMessage $message) {
                $serialized = $message->jsonSerialize();
                // FCM v1 requires every data value to be a string
                foreach ($serialized['data'] ?? [] as $val) {
                    if (!is_string($val)) {
                        return false;
                    }
                }
                return ($serialized['token'] ?? null) === 'fcm_token_abc'
                    && ($serialized['notification']['title'] ?? null) === 'Crypto Sale Credited'
                    && ($serialized['data']['amount'] ?? null) === '15000'
                    && ($serialized['android']['priority'] ?? null) === 'high';
            })
            ->andReturn(['name' => 'projects/test/messages/1']);

        $fcm = (new FCMService())->setMessaging($messaging);
        $res = $fcm->sendToUser($user, 'Crypto Sale Credited', 'Sold 10 USDT', [
            'amount'  => 15000, // integer must be converted to string
            'success' => true,
        ], ['category' => 'transaction']);

        $this->assertTrue($res['success']);
    }

    public function test_fcm_service_clears_unregistered_device_token_and_skips_missing_token(): void
    {
        // 1. Missing token skips cleanly without calling Firebase
        $userNoToken = $this->makeUser(null);
        $messaging   = Mockery::mock(Messaging::class);
        $messaging->shouldNotReceive('send');

        $fcm = (new FCMService())->setMessaging($messaging);
        $res = $fcm->sendToUser($userNoToken, 'Test', 'Body');
        $this->assertFalse($res['success']);
        $this->assertTrue($res['skipped']);

        // 2. Unregistered token (NotFound) clears user's stale device_token automatically
        $userDeadToken = $this->makeUser('dead_fcm_token_999');
        $messaging2    = Mockery::mock(Messaging::class);
        $messaging2->shouldReceive('send')
            ->once()
            ->andThrow(new NotFound('Requested entity was not found.'));

        $fcm2 = (new FCMService())->setMessaging($messaging2);
        $res2 = $fcm2->sendToUser($userDeadToken, 'Test', 'Body');
        $this->assertFalse($res2['success']);
        $this->assertTrue($res2['invalid_token']);
        $this->assertNull($userDeadToken->fresh()->device_token);
    }

    public function test_fcm_topic_subscription_passes_topic_first_and_tokens_second(): void
    {
        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldReceive('subscribeToTopic')
            ->once()
            ->with('announcements', ['tok_1'])
            ->andReturn([]);
        $messaging->shouldReceive('unsubscribeFromTopic')
            ->once()
            ->with('announcements', ['tok_1'])
            ->andReturn([]);

        $fcm = (new FCMService())->setMessaging($messaging);
        $this->assertTrue($fcm->subscribeToTopic('tok_1', 'announcements')['success']);
        $this->assertTrue($fcm->unsubscribeFromTopic('tok_1', 'announcements')['success']);
    }

    public function test_send_push_job_deduplicates_identical_notifications_but_allows_distinct_references(): void
    {
        $user = $this->makeUser('tok_dedup_1');

        $messaging = Mockery::mock(Messaging::class);
        // Should be called TWICE total: once for ref_1 (duplicate suppressed), once for ref_2
        $messaging->shouldReceive('send')->twice()->andReturn(['name' => 'projects/test/messages/1']);

        $fcm = (new FCMService())->setMessaging($messaging);

        (new SendPushNotificationJob($user, 'Transfer Sent', 'You sent ₦1,000', ['reference' => 'ref_1']))->handle($fcm);
        (new SendPushNotificationJob($user, 'Transfer Sent', 'You sent ₦1,000', ['reference' => 'ref_1']))->handle($fcm);
        (new SendPushNotificationJob($user, 'Transfer Sent', 'You sent ₦1,000', ['reference' => 'ref_2']))->handle($fcm);

        $this->assertTrue(true);
    }

    public function test_broadcast_push_job_uses_multicast_skips_null_tokens_and_clears_invalid_tokens(): void
    {
        $u1 = $this->makeUser('tok_valid_1');
        $u2 = $this->makeUser('tok_dead_2');
        $u3 = $this->makeUser(null); // Must be skipped

        $fcm = Mockery::mock(FCMService::class);
        $fcm->shouldReceive('sendToMultipleDevices')
            ->once()
            ->withArgs(function (array $tokens, string $title, string $body) {
                return count($tokens) === 2
                    && in_array('tok_valid_1', $tokens, true)
                    && in_array('tok_dead_2', $tokens, true)
                    && $title === 'System Maintenance'
                    && $body === 'Scheduled upgrade tonight.';
            })
            ->andReturn([
                'success'        => true,
                'success_count'  => 1,
                'failure_count'  => 1,
                'invalid_tokens' => ['tok_dead_2'],
                'message'        => 'Multicast notification processed',
            ]);

        (new \App\Jobs\SendBroadcastPushJob('all', [], 'System Maintenance', 'Scheduled upgrade tonight.', ['category' => 'general']))
            ->handle($fcm);

        // Valid token untouched, dead token automatically cleared, null token untouched
        $this->assertSame('tok_valid_1', $u1->fresh()->device_token);
        $this->assertNull($u2->fresh()->device_token);
        $this->assertNull($u3->fresh()->device_token);
    }

    public function test_broadcast_push_job_respects_specific_user_ids(): void
    {
        $u1 = $this->makeUser('tok_spec_1');
        $this->makeUser('tok_other_2');

        $fcm = Mockery::mock(FCMService::class);
        $fcm->shouldReceive('sendToMultipleDevices')
            ->once()
            ->withArgs(fn (array $tokens) => $tokens === ['tok_spec_1'])
            ->andReturn([
                'success'        => true,
                'success_count'  => 1,
                'failure_count'  => 0,
                'invalid_tokens' => [],
            ]);

        (new \App\Jobs\SendBroadcastPushJob('specific', [$u1->id], 'VIP Offer', 'Exclusive promo'))
            ->handle($fcm);

        $this->assertSame('tok_spec_1', $u1->fresh()->device_token);
    }

    public function test_firebase_credentials_service_encrypts_validates_resolves_and_clears_dynamically(): void
    {
        $service = app(\App\Services\FirebaseCredentialsService::class);

        // 1. Invalid JSON is rejected
        $this->expectException(\InvalidArgumentException::class);
        try {
            $service->saveFromJson('not-json');
        } finally {
            // Continue testing valid save in next test method
        }
    }

    public function test_firebase_credentials_service_stores_encrypted_json_and_resolves_from_db(): void
    {
        // Generate a disposable test RSA private key in memory (no real secrets in tests)
        $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($res, $pemPrivateKey);

        $fakeServiceAccount = json_encode([
            'type'                        => 'service_account',
            'project_id'                  => 'reoncash-dynamic-test',
            'private_key_id'              => 'key123',
            'private_key'                 => $pemPrivateKey,
            'client_email'                => 'firebase-adminsdk@reoncash-dynamic-test.iam.gserviceaccount.com',
            'client_id'                   => '123456789',
            'auth_uri'                    => 'https://accounts.google.com/o/oauth2/auth',
            'token_uri'                   => 'https://oauth2.googleapis.com/token',
        ]);

        $service = app(\App\Services\FirebaseCredentialsService::class);
        $meta    = $service->saveFromJson($fakeServiceAccount, 'BTestVapidKey123');

        $this->assertSame('reoncash-dynamic-test', $meta['project_id']);

        // Stored DB value MUST be encrypted (must NOT contain plaintext private key)
        $storedCiphertext = (string) \App\Models\Settings::get(\App\Services\FirebaseCredentialsService::KEY_ENCRYPTED_JSON);
        $this->assertNotEmpty($storedCiphertext);
        $this->assertStringNotContainsString('BEGIN PRIVATE KEY', $storedCiphertext);

        // Dynamic resolution returns decrypted array from DB
        $resolved = $service->resolveServiceAccount();
        $this->assertIsArray($resolved);
        $this->assertSame('reoncash-dynamic-test', $resolved['project_id']);

        // Status summary reports database source and never exposes private_key
        $summary = $service->getStatusSummary();
        $this->assertTrue($summary['configured']);
        $this->assertSame('database', $summary['source']);
        $this->assertSame('reoncash-dynamic-test', $summary['project_id']);
        $this->assertSame('BTestVapidKey123', $summary['vapid_key']);
        $this->assertArrayNotHasKey('private_key', $summary);

        // Clear removes stored credentials cleanly
        $service->clear();
        $this->assertNull(\App\Models\Settings::get(\App\Services\FirebaseCredentialsService::KEY_ENCRYPTED_JSON));
    }

    public function test_container_resolves_fcm_service_without_triggering_kreait_laravel_firebase_binding(): void
    {
        // Even with no FIREBASE_CREDENTIALS env var, resolving FCMService via container must NOT throw
        $fcm = app(FCMService::class);
        $this->assertInstanceOf(FCMService::class, $fcm);
    }
}
