<?php

namespace Tests\Feature\Admin;

use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use Database\Seeders\PlatformSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminSettingsAndAdminsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlatformSettingSeeder::class);
    }

    private function makeAdmin(string $role = PlatformAdmin::ROLE_SUPER_ADMIN, string $email = 'super@example.test'): PlatformAdmin
    {
        return PlatformAdmin::query()->create([
            'name' => 'Admin '.$role,
            'email' => $email,
            'password' => 'AdminPassword123!',
            'role' => $role,
        ]);
    }

    public function test_super_admin_can_update_platform_settings(): void
    {
        $super = $this->makeAdmin();

        $this->actingAs($super, 'platform_admin')->get('/admin/settings')
            ->assertOk()
            ->assertSee('SaaS POS');

        $this->actingAs($super, 'platform_admin')->put('/admin/settings', [
            'platform_name' => 'My POS Cloud',
            'support_email' => 'help@mypos.test',
            'default_currency' => 'eur',
            'default_trial_days' => '21',
        ])->assertRedirect(route('admin.settings.edit'));

        $this->assertSame('My POS Cloud', PlatformSetting::get('platform_name'));
        $this->assertSame('help@mypos.test', PlatformSetting::get('support_email'));
        $this->assertSame('EUR', PlatformSetting::get('default_currency'));
        $this->assertSame('21', PlatformSetting::get('default_trial_days'));

        $this->actingAs($super, 'platform_admin')->get('/admin/settings')
            ->assertOk()
            ->assertSee('My POS Cloud')
            ->assertSee('help@mypos.test');
    }

    public function test_platform_settings_validation(): void
    {
        $super = $this->makeAdmin();

        $this->actingAs($super, 'platform_admin')->from('/admin/settings')->put('/admin/settings', [
            'platform_name' => '',
            'support_email' => 'not-an-email',
            'default_currency' => 'US',
            'default_trial_days' => '999',
        ])->assertSessionHasErrors(['platform_name', 'support_email', 'default_currency', 'default_trial_days']);

        $this->assertSame('SaaS POS', PlatformSetting::get('platform_name'));
    }

    public function test_finance_admin_cannot_open_settings_or_admins(): void
    {
        $finance = $this->makeAdmin(PlatformAdmin::ROLE_FINANCE_ADMIN, 'finance@example.test');

        $this->actingAs($finance, 'platform_admin')->get('/admin/settings')->assertForbidden();
        $this->actingAs($finance, 'platform_admin')->put('/admin/settings', [])->assertForbidden();
        $this->actingAs($finance, 'platform_admin')->get('/admin/admins')->assertForbidden();
        $this->actingAs($finance, 'platform_admin')->post('/admin/admins', [])->assertForbidden();
    }

    public function test_super_admin_can_create_another_admin(): void
    {
        $super = $this->makeAdmin();

        $this->actingAs($super, 'platform_admin')->post('/admin/admins', [
            'name' => 'New Finance',
            'email' => 'newfinance@example.test',
            'role' => PlatformAdmin::ROLE_FINANCE_ADMIN,
            'password' => 'StrongPass1234',
            'password_confirmation' => 'StrongPass1234',
        ])->assertRedirect(route('admin.admins.index'));

        $created = PlatformAdmin::query()->where('email', 'newfinance@example.test')->firstOrFail();
        $this->assertSame(PlatformAdmin::ROLE_FINANCE_ADMIN, $created->role);
        $this->assertTrue($created->is_active);
        $this->assertTrue(Hash::check('StrongPass1234', $created->password));

        // Duplicate email and weak password are rejected.
        $this->actingAs($super, 'platform_admin')->from('/admin/admins')->post('/admin/admins', [
            'name' => 'Duplicate',
            'email' => 'newfinance@example.test',
            'role' => PlatformAdmin::ROLE_SUPPORT_ADMIN,
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrors(['email', 'password']);

        $this->assertSame(2, PlatformAdmin::query()->count());
    }

    public function test_super_admin_can_toggle_admins_but_not_self(): void
    {
        $super = $this->makeAdmin();
        $support = $this->makeAdmin(PlatformAdmin::ROLE_SUPPORT_ADMIN, 'support@example.test');

        $this->actingAs($super, 'platform_admin')->post('/admin/admins/'.$support->id.'/toggle')
            ->assertRedirect();
        $this->assertFalse($support->fresh()->is_active);

        $this->actingAs($super, 'platform_admin')->post('/admin/admins/'.$support->id.'/toggle')
            ->assertRedirect();
        $this->assertTrue($support->fresh()->is_active);

        $this->actingAs($super, 'platform_admin')->from('/admin/admins')
            ->post('/admin/admins/'.$super->id.'/toggle')
            ->assertSessionHasErrors('admin');
        $this->assertTrue($super->fresh()->is_active);
    }

    public function test_super_admin_can_reset_an_admin_password(): void
    {
        $super = $this->makeAdmin();
        $finance = $this->makeAdmin(PlatformAdmin::ROLE_FINANCE_ADMIN, 'finance@example.test');
        $finance->forceFill(['two_factor_code_hash' => 'something', 'two_factor_expires_at' => now()->addMinutes(5)])->save();

        $this->actingAs($super, 'platform_admin')->post('/admin/admins/'.$finance->id.'/reset-password', [
            'password' => 'NewStrongPass123',
            'password_confirmation' => 'NewStrongPass123',
        ])->assertRedirect(route('admin.admins.index'));

        $finance->refresh();
        $this->assertTrue(Hash::check('NewStrongPass123', $finance->password));
        $this->assertNull($finance->two_factor_code_hash);
        $this->assertNull($finance->two_factor_expires_at);
    }
}
