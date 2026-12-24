<?php

namespace Tests\Feature\Admin;

use App\Models\PlatformAdmin;
use App\Notifications\PlatformAdminLoginCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(array $overrides = []): PlatformAdmin
    {
        $admin = PlatformAdmin::query()->create([
            'name' => 'Super Admin',
            'email' => 'super@example.test',
            'password' => 'AdminPassword123!',
            'role' => PlatformAdmin::ROLE_SUPER_ADMIN,
        ]);

        if (array_key_exists('is_active', $overrides)) {
            $admin->is_active = (bool) $overrides['is_active'];
            $admin->save();
        }

        return $admin;
    }

    public function test_guest_is_redirected_to_admin_login(): void
    {
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->get('/admin/businesses')->assertRedirect(route('admin.login'));
        $this->get('/admin/login')->assertOk()->assertSee('Admin sign in');
    }

    public function test_business_user_is_not_an_admin(): void
    {
        $businessUser = \App\Models\User::factory()->create();

        $this->actingAs($businessUser)->get('/admin')->assertRedirect(route('admin.login'));
    }

    public function test_admin_login_requires_password_and_email_code(): void
    {
        Notification::fake();
        $admin = $this->makeAdmin();

        $this->post('/admin/login', [
            'email' => 'super@example.test',
            'password' => 'AdminPassword123!',
        ])->assertRedirect(route('admin.mfa'));

        $this->assertGuest('platform_admin');
        $admin->refresh();
        $this->assertNotNull($admin->two_factor_code_hash);
        $this->assertNotNull($admin->two_factor_expires_at);

        $code = null;
        Notification::assertSentTo($admin, PlatformAdminLoginCode::class, function (PlatformAdminLoginCode $notification) use (&$code) {
            $code = $notification->code;

            return true;
        });
        $this->assertNotNull($code);

        $this->get('/admin/mfa')->assertOk()->assertSee('Enter your one-time code');

        $this->post('/admin/mfa', ['code' => $code])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin, 'platform_admin');
        $admin->refresh();
        $this->assertNull($admin->two_factor_code_hash);
        $this->assertNotNull($admin->last_login_at);

        $this->get('/admin')->assertOk()->assertSee('Platform overview');
    }

    public function test_wrong_password_is_rejected(): void
    {
        Notification::fake();
        $this->makeAdmin();

        $this->from('/admin/login')->post('/admin/login', [
            'email' => 'super@example.test',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest('platform_admin');
        Notification::assertNothingSent();
    }

    public function test_inactive_admin_cannot_login(): void
    {
        Notification::fake();
        $this->makeAdmin(['is_active' => false]);

        $this->from('/admin/login')->post('/admin/login', [
            'email' => 'super@example.test',
            'password' => 'AdminPassword123!',
        ])->assertSessionHasErrors('email');

        $this->assertGuest('platform_admin');
        Notification::assertNothingSent();
    }

    public function test_wrong_mfa_code_is_rejected(): void
    {
        Notification::fake();
        $admin = $this->makeAdmin();

        $this->post('/admin/login', [
            'email' => 'super@example.test',
            'password' => 'AdminPassword123!',
        ]);

        $this->from('/admin/mfa')->post('/admin/mfa', ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertGuest('platform_admin');
    }

    public function test_expired_mfa_code_is_rejected(): void
    {
        Notification::fake();
        $admin = $this->makeAdmin();

        $this->post('/admin/login', [
            'email' => 'super@example.test',
            'password' => 'AdminPassword123!',
        ]);

        $code = null;
        Notification::assertSentTo($admin, PlatformAdminLoginCode::class, function (PlatformAdminLoginCode $notification) use (&$code) {
            $code = $notification->code;

            return true;
        });

        $admin->refresh();
        $admin->two_factor_expires_at = now()->subMinute();
        $admin->save();

        $this->post('/admin/mfa', ['code' => $code])->assertRedirect(route('admin.login'));
        $this->assertGuest('platform_admin');
    }

    public function test_admin_can_logout(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'platform_admin')->post('/admin/logout')
            ->assertRedirect(route('admin.login'));

        $this->assertGuest('platform_admin');
    }

    public function test_deactivated_admin_session_is_ended(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'platform_admin');

        $admin->is_active = false;
        $admin->save();

        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->assertGuest('platform_admin');
    }
}
