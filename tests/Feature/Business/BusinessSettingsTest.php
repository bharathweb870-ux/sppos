<?php

namespace Tests\Feature\Business;

use App\Models\Branch;
use App\Models\BranchUserAccess;
use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessSetting;
use App\Models\BusinessType;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Services\BusinessProvisioner;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BusinessSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BusinessTypeSeeder::class, PermissionSeeder::class, SubscriptionPlanSeeder::class]);

        [$this->owner, $this->business] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Settings Biz',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Settings Owner',
            'email' => 'owner@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000001',
            'country' => 'Testland',
            'address' => '1 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $this->owner->forceFill(['email_verified_at' => now()])->save();

        $plan = \App\Models\SubscriptionPlan::query()->where('slug', 'trial')->firstOrFail();
        $subscription = new \App\Models\Subscription([
            'subscription_plan_id' => $plan->id,
            'status' => \App\Models\Subscription::STATUS_TRIAL,
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'trial_ends_at' => now()->addDays((int) $plan->trial_days),
        ]);
        $subscription->business_id = $this->business->id;
        $subscription->save();
    }

    private function settings(): BusinessSetting
    {
        return BusinessSetting::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->firstOrFail();
    }

    private function addStaff(string $email, string $roleSlug): User
    {
        $branch = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('code', 'MAIN')->firstOrFail();

        $user = User::factory()->create(['email' => $email, 'email_verified_at' => now()]);

        $membership = new BusinessMembership(['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        $membership->business_id = $this->business->id;
        $membership->save();

        $role = Role::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('slug', $roleSlug)->firstOrFail();
        $userRole = new UserRole(['user_id' => $user->id, 'role_id' => $role->id]);
        $userRole->business_id = $this->business->id;
        $userRole->save();

        $access = new BranchUserAccess(['user_id' => $user->id, 'branch_id' => $branch->id]);
        $access->business_id = $this->business->id;
        $access->save();

        return $user->fresh();
    }

    public function test_owner_can_update_profile_and_logo(): void
    {
        Storage::fake('local');

        $this->actingAs($this->owner)->get('/settings')
            ->assertOk()
            ->assertSee('Business settings')
            ->assertSee('Business profile & logo', false);

        $this->actingAs($this->owner)->put('/settings/profile', [
            'business_name' => 'Renamed Biz',
            'mobile' => '+19999999999',
            'address' => '9 New Street',
            'currency' => 'eur',
            'timezone' => 'Europe/London',
            'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
        ])->assertRedirect(route('settings.edit'));

        $this->business->refresh();
        $this->assertSame('Renamed Biz', $this->business->name);
        $this->assertSame('renamed-biz', $this->business->slug);
        $this->assertSame('EUR', $this->business->currency);
        $this->assertSame('Europe/London', $this->business->timezone);

        $firstLogo = $this->settings()->logo_path;
        $this->assertNotNull($firstLogo);
        Storage::disk('local')->assertExists($firstLogo);
        $this->actingAs($this->owner)->get(route('business.logo'))->assertOk();

        // A new upload replaces the old file.
        $this->actingAs($this->owner)->put('/settings/profile', [
            'business_name' => 'Renamed Biz',
            'currency' => 'EUR',
            'timezone' => 'Europe/London',
            'logo' => UploadedFile::fake()->image('logo2.png', 200, 200),
        ])->assertRedirect(route('settings.edit'));

        $secondLogo = $this->settings()->logo_path;
        $this->assertNotSame($firstLogo, $secondLogo);
        Storage::disk('local')->assertMissing($firstLogo);
        Storage::disk('local')->assertExists($secondLogo);
    }

    public function test_profile_validation_and_bad_logo_rejected(): void
    {
        Storage::fake('local');

        $this->actingAs($this->owner)->from('/settings')->put('/settings/profile', [
            'business_name' => '',
            'currency' => 'US',
            'timezone' => 'Not/AZone',
            'logo' => UploadedFile::fake()->create('evil.php', 10, 'application/x-php'),
        ])->assertSessionHasErrors(['business_name', 'currency', 'timezone', 'logo']);

        $this->assertSame('Settings Biz', $this->business->fresh()->name);
        $this->assertNull($this->settings()->logo_path);
    }

    public function test_owner_can_update_tax_invoice_and_receipt_settings(): void
    {
        $this->actingAs($this->owner)->put('/settings/tax', [
            'tax_enabled' => '1',
            'default_tax_rate' => '15.5',
            'invoice_prefix' => 'abc',
            'receipt_footer' => 'Thank you for shopping with us!',
        ])->assertRedirect(route('settings.edit'));

        $settings = $this->settings();
        $this->assertTrue($settings->tax_enabled);
        $this->assertSame('15.50', $settings->default_tax_rate);
        $this->assertSame('ABC', $settings->invoice_prefix);
        $this->assertSame('Thank you for shopping with us!', $settings->receipt_footer);

        $this->actingAs($this->owner)->from('/settings')->put('/settings/tax', [
            'default_tax_rate' => '200',
            'invoice_prefix' => 'bad prefix',
            'receipt_footer' => str_repeat('x', 300),
        ])->assertSessionHasErrors(['default_tax_rate', 'invoice_prefix', 'receipt_footer']);
    }

    public function test_settings_permissions(): void
    {
        $cashier = $this->addStaff('cashier@example.test', 'cashier');
        $this->actingAs($cashier)->get('/settings')->assertForbidden();
        $this->actingAs($cashier)->put('/settings/tax', ['default_tax_rate' => '5'])->assertForbidden();

        // Accountant can view settings but cannot change them.
        $accountant = $this->addStaff('accountant@example.test', 'accountant');
        $this->actingAs($accountant)->get('/settings')->assertOk()->assertSee('cannot change them');
        $this->actingAs($accountant)->put('/settings/profile', [
            'business_name' => 'Hacked', 'currency' => 'USD', 'timezone' => 'UTC',
        ])->assertForbidden();
        $this->actingAs($accountant)->put('/settings/tax', [
            'default_tax_rate' => '5', 'invoice_prefix' => 'HACK',
        ])->assertForbidden();

        $this->assertSame('Settings Biz', $this->business->fresh()->name);
    }

    public function test_settings_changes_only_affect_own_business(): void
    {
        [$otherOwner, $otherBusiness] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Other Biz',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Other Owner',
            'email' => 'other@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000002',
            'country' => 'Testland',
            'address' => '2 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $otherOwner->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($this->owner)->put('/settings/profile', [
            'business_name' => 'Alpha Renamed',
            'currency' => 'GBP',
            'timezone' => 'Europe/London',
        ])->assertRedirect(route('settings.edit'));

        $this->actingAs($this->owner)->put('/settings/tax', [
            'tax_enabled' => '1',
            'default_tax_rate' => '20',
            'invoice_prefix' => 'ALP',
            'receipt_footer' => 'Alpha thanks you',
        ])->assertRedirect(route('settings.edit'));

        $otherBusiness->refresh();
        $this->assertSame('Other Biz', $otherBusiness->name);
        $this->assertSame('USD', $otherBusiness->currency);
        $this->assertSame('UTC', $otherBusiness->timezone);

        $otherSettings = BusinessSetting::query()->withoutGlobalScope('business')
            ->where('business_id', $otherBusiness->id)->firstOrFail();
        $this->assertSame('INV', $otherSettings->invoice_prefix);
        $this->assertSame('0.00', $otherSettings->default_tax_rate);
        $this->assertNull($otherSettings->receipt_footer);
    }

    public function test_navigation_links_follow_permissions(): void
    {
        $this->actingAs($this->owner)->get('/dashboard')
            ->assertOk()
            ->assertSee(route('branches.index'))
            ->assertSee(route('employees.index'))
            ->assertSee(route('roles.index'))
            ->assertSee(route('settings.edit'));

        $cashier = $this->addStaff('cashier-nav@example.test', 'cashier');
        $this->actingAs($cashier)->get('/dashboard')->assertRedirect(route('cash.index'));
        $this->actingAs($cashier)->get('/cash-registers')
            ->assertOk()
            ->assertDontSee(route('branches.index'))
            ->assertDontSee(route('employees.index'))
            ->assertDontSee(route('products.index'))
            ->assertDontSee(route('settings.edit'));
    }
}
