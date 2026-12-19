<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class UserSoftDeleteAndLoginBlockTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Mail::fake();
        Http::fake();

        Route::middleware('web')->group(base_path('routes/admin.php'));
        app('router')->getRoutes()->refreshNameLookups();
        app('router')->getRoutes()->refreshActionLookups();
    }

    private function createAdmin(): Admin
    {
        return Admin::create([
            'first_name' => 'Super',
            'last_name'  => 'Admin',
            'email'      => 'softdel-admin-' . uniqid() . '@reoncash.test',
            'password'   => Hash::make('secret123'),
            'role'       => 'super_admin',
            'is_active'  => true,
        ]);
    }

    private function createVerifiedUser(): array
    {
        $email = 'user-' . uniqid() . '@reoncash.test';
        $user  = User::factory()->create([
            'email'                 => $email,
            'password'              => Hash::make('Password123!'),
            'pin'                   => Hash::make('1234'),
            'email_verified_at'     => now(),
            'is_active'             => true,
            'is_ban'                => false,
            'is_account_restricted' => false,
            'phone'                 => '080' . random_int(10000000, 99999999),
        ]);

        $wallet = Wallet::create([
            'user_id' => $user->id,
            'amount'  => '5000.00',
            'status'  => 'active',
        ]);

        return [$user, $wallet];
    }

    public function test_unauthenticated_cannot_access_deleted_users_or_soft_delete(): void
    {
        [$user] = $this->createVerifiedUser();

        $this->get(route('deleted.users'))->assertRedirect(route('admin.login'));
        $this->get(route('deleted.users.data'))->assertRedirect(route('admin.login'));
        $this->delete(route('admin.users.soft-delete', $user->id))->assertRedirect(route('admin.login'));
        $this->post(route('admin.users.restore', $user->id))->assertRedirect(route('admin.login'));

        $this->assertNull($user->fresh()->deleted_at);
    }

    public function test_admin_soft_delete_blocks_all_logins_revokes_tokens_and_restore_reenables_login(): void
    {
        $admin = $this->createAdmin();
        [$user, $wallet] = $this->createVerifiedUser();

        // Issue an active Sanctum token before deletion
        $plainToken = $user->createToken('mobile_app')->plainTextToken;
        $this->assertSame(1, $user->tokens()->count());

        // 1. Admin soft-deletes the user
        $this->actingAs($admin, 'admin')
            ->delete(route('admin.users.soft-delete', $user->id))
            ->assertRedirect(route('admin.management'));

        // Record is soft-deleted (still exists in DB), wallet locked, tokens wiped
        $trashed = User::withTrashed()->findOrFail($user->id);
        $this->assertTrue($trashed->trashed());
        $this->assertSame('locked', $wallet->fresh()->status);
        $this->assertSame(0, $trashed->tokens()->count());

        // 2. Deleted Users admin page & DataTables JSON expose the soft-deleted user
        $this->actingAs($admin, 'admin')
            ->get(route('deleted.users'))
            ->assertOk()
            ->assertSee('deleted-users-datatable');

        $this->actingAs($admin, 'admin')
            ->getJson(route('deleted.users.data', ['draw' => 1, 'start' => 0, 'length' => 25]))
            ->assertOk()
            ->assertSee($user->email);

        // 3. Soft-deleted user CANNOT log in via password
        $this->postJson('/api/auth/login', [
            'email_or_username' => $user->email,
            'password'          => 'Password123!',
            'device_id'         => 'dev-softdel-' . uniqid(),
        ])->assertStatus(403)
          ->assertJsonPath('status', false);

        // 4. Soft-deleted user CANNOT log in via PIN
        $this->postJson('/api/auth/login-pin', [
            'email'        => $user->email,
            'pin'          => '1234',
            'device_token' => 'test_device_token_123',
        ])->assertStatus(403)
          ->assertJsonPath('status', false);

        // 5. Previously issued Sanctum bearer token is rejected
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer ' . $plainToken])
            ->getJson('/api/user')
            ->assertStatus(401);

        // 6. Admin restores the user -> user can log in again
        $this->actingAs($admin, 'admin')
            ->post(route('admin.users.restore', $user->id))
            ->assertRedirect();

        $restored = User::findOrFail($user->id);
        $this->assertFalse($restored->trashed());
        $this->assertSame('active', $wallet->fresh()->status);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', [
            'email_or_username' => $user->email,
            'password'          => 'Password123!',
            'device_id'         => 'dev-restore-' . uniqid(),
        ])->assertOk()
          ->assertJsonPath('status', true);
    }

    public function test_suspended_and_banned_users_cannot_login_or_use_existing_tokens(): void
    {
        $admin = $this->createAdmin();

        // === A. Suspended (Restricted) User ===
        [$suspendedUser] = $this->createVerifiedUser();
        $suspendedToken  = $suspendedUser->createToken('mobile_app')->plainTextToken;

        $this->actingAs($admin, 'admin')
            ->post(route('admin.users.toggle-restrict', $suspendedUser->id))
            ->assertRedirect();

        $this->assertTrue((bool) $suspendedUser->fresh()->is_account_restricted);
        $this->assertSame(0, $suspendedUser->fresh()->tokens()->count());

        // Password login blocked with 403
        $this->postJson('/api/auth/login', [
            'email_or_username' => $suspendedUser->email,
            'password'          => 'Password123!',
            'device_id'         => 'dev-susp-' . uniqid(),
        ])->assertStatus(403)
          ->assertJsonPath('status', false);

        // PIN login blocked with 403
        $this->postJson('/api/auth/login-pin', [
            'email'        => $suspendedUser->email,
            'pin'          => '1234',
            'device_token' => 'test_device_token_123',
        ])->assertStatus(403)
          ->assertJsonPath('status', false);

        // Revoked token rejected with 401
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer ' . $suspendedToken])
            ->getJson('/api/user')
            ->assertStatus(401);

        // Even if a token existed in DB (e.g. direct DB flip to suspended), verified.account middleware blocks with 403
        $this->app['auth']->forgetGuards();
        $freshToken = $suspendedUser->createToken('bypass_test')->plainTextToken;
        $this->withHeaders(['Authorization' => 'Bearer ' . $freshToken])
            ->getJson('/api/user')
            ->assertStatus(403)
            ->assertJsonPath('status', false);

        // === B. Banned User ===
        [$bannedUser] = $this->createVerifiedUser();
        $bannedToken  = $bannedUser->createToken('mobile_app')->plainTextToken;

        $this->actingAs($admin, 'admin')
            ->post(route('admin.users.toggle-ban', $bannedUser->id))
            ->assertRedirect();

        $this->assertTrue((bool) $bannedUser->fresh()->is_ban);
        $this->assertSame(0, $bannedUser->fresh()->tokens()->count());

        $this->postJson('/api/auth/login', [
            'email_or_username' => $bannedUser->email,
            'password'          => 'Password123!',
            'device_id'         => 'dev-ban-' . uniqid(),
        ])->assertStatus(403)
          ->assertJsonPath('status', false);

        $this->postJson('/api/auth/login-pin', [
            'email'        => $bannedUser->email,
            'pin'          => '1234',
            'device_token' => 'test_device_token_123',
        ])->assertStatus(403)
          ->assertJsonPath('status', false);

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer ' . $bannedToken])
            ->getJson('/api/user')
            ->assertStatus(401);
    }
}
