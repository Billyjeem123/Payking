<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Settings;
use App\Services\ImageUrlConverter;
use App\Services\UploadService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageStorageProviderTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            if (!Schema::hasTable('admins')) {
                Schema::create('admins', function (Blueprint $table) {
                    $table->id();
                    $table->string('first_name')->nullable();
                    $table->string('last_name')->nullable();
                    $table->string('email')->unique();
                    $table->string('password');
                    $table->string('role')->default('super-admin');
                    $table->boolean('is_active')->default(true);
                    $table->text('permissions')->nullable();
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
        }
    }

    public function test_admin_can_switch_image_storage_provider_to_local_and_rejects_invalid_provider(): void
    {
        $admin = Admin::create([
            'first_name' => 'Storage',
            'last_name' => 'Admin',
            'email' => 'storage-admin@payking.test',
            'password' => bcrypt('secret123'),
            'role' => 'super-admin',
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->from('/admin/manage-provider')
            ->post(route('user.save-provider'), [
                'image_storage_provider' => 'local',
            ]);

        $response->assertRedirect('/admin/manage-provider')
            ->assertSessionHas('success');

        $this->assertSame('local', Settings::get('image_storage_provider'));

        $invalidResponse = $this->actingAs($admin, 'admin')
            ->from('/admin/manage-provider')
            ->post(route('user.save-provider'), [
                'image_storage_provider' => 'invalid_storage',
            ]);

        $invalidResponse->assertSessionHasErrors('image_storage_provider');
    }

    public function test_local_storage_provider_stores_single_multiple_and_kyc_url_images_on_server(): void
    {
        Storage::fake('public');
        Http::fake([
            'https://remote.example.test/selfie.png' => Http::response('fake-png-binary-content', 200, [
                'Content-Type' => 'image/png',
            ]),
        ]);

        Settings::set('image_storage_provider', 'local');

        $uploadService = app(UploadService::class);
        $this->assertSame('local', $uploadService->getActiveStorageProvider());

        // 1. Single image upload stored on public disk
        $singleFile = UploadedFile::fake()->create('avatar.png', 12, 'image/png');
        $singleResult = $uploadService->processSingleImageUpload(['image' => $singleFile]);

        $this->assertStringStartsWith('images/', $singleResult['path']);
        $this->assertStringContainsString('/storage/images/', $singleResult['url']);
        Storage::disk('public')->assertExists($singleResult['path']);

        // 2. Multiple image upload stored on public disk
        $multiFiles = [
            UploadedFile::fake()->create('card1.jpg', 10, 'image/jpeg'),
            UploadedFile::fake()->create('card2.webp', 10, 'image/webp'),
        ];
        $multiResults = $uploadService->processMultipleImageUploads(['images' => $multiFiles]);

        $this->assertCount(2, $multiResults);
        foreach ($multiResults as $item) {
            Storage::disk('public')->assertExists($item['path']);
        }

        // 3. Disallowed extension (.php) is rejected with 422 instead of saved on disk
        $phpNamedFile = UploadedFile::fake()->create('shell.php', 5, 'text/plain');
        $rejected = false;
        try {
            $uploadService->processSingleImageUpload(['image' => $phpNamedFile]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $rejected = ($e->getStatusCode() === 422);
        }
        $this->assertTrue($rejected, 'Disallowed .php upload must be rejected with 422.');

        // 4. Remote KYC image URL is saved locally under kyc_images/ and idempotent on already-local URLs
        $converter = app(ImageUrlConverter::class);
        $kycUrl = $converter->saveImageFromUrl('https://remote.example.test/selfie.png');

        $this->assertNotNull($kycUrl);
        $this->assertStringContainsString('/storage/kyc_images/', $kycUrl);
        $this->assertSame($kycUrl, $converter->saveImageFromUrl($kycUrl));
        $this->assertCount(1, Storage::disk('public')->files('kyc_images'));

        // Confirm Cloudinary API was never called in local mode
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'api.cloudinary.com'));
    }

    public function test_cloudinary_provider_remains_default_and_calls_cloudinary_api(): void
    {
        Settings::where('key', 'image_storage_provider')->delete();
        config([
            'services.cloudinary.cloud_name' => 'demo-cloud',
            'services.cloudinary.api_key' => 'demo-key',
            'services.cloudinary.api_secret' => 'demo-secret',
        ]);

        Http::fake([
            'https://api.cloudinary.com/v1_1/demo-cloud/auto/upload' => Http::response([
                'public_id' => 'images/cloud_123',
                'secure_url' => 'https://res.cloudinary.com/demo-cloud/image/upload/images/cloud_123.png',
            ], 200),
        ]);

        $uploadService = app(UploadService::class);
        $this->assertSame('cloudinary', $uploadService->getActiveStorageProvider());

        $file = UploadedFile::fake()->create('banner.png', 10, 'image/png');
        $result = $uploadService->processSingleImageUpload(['image' => $file]);

        $this->assertSame('images/cloud_123', $result['path']);
        $this->assertSame('https://res.cloudinary.com/demo-cloud/image/upload/images/cloud_123.png', $result['url']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.cloudinary.com/v1_1/demo-cloud/auto/upload'));
    }

    public function test_kyc_document_url_normalizer_fixes_scheme_less_host_urls(): void
    {
        $kyc = new \App\Models\Kyc([
            'selfie_image' => 'staging.paykingweb.com/storage/kyc_images/4b16fp_1798727103.jpg',
            'id_back_url' => 'staging.paykingweb.com/storage/kyc_images/back_1798727103.jpg',
            'bv_image_url' => 'staging.paykingweb.com/storage/kyc_images/bvn_1798727103.jpg',
            'id_image_url' => 'https://res.cloudinary.com/demo/image/upload/v1/id.jpg',
        ]);

        $this->assertSame(
            'https://staging.paykingweb.com/storage/kyc_images/4b16fp_1798727103.jpg',
            $kyc->selfie_image
        );
        $this->assertSame(
            'https://staging.paykingweb.com/storage/kyc_images/back_1798727103.jpg',
            $kyc->id_back_url
        );
        $this->assertSame(
            'https://staging.paykingweb.com/storage/kyc_images/bvn_1798727103.jpg',
            $kyc->bv_image_url
        );
        $this->assertSame(
            'https://res.cloudinary.com/demo/image/upload/v1/id.jpg',
            $kyc->id_image_url
        );
    }
}
