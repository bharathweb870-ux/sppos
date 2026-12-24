<?php

namespace Tests\Feature\Admin;

use App\Models\Business;
use App\Models\BusinessType;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Services\BusinessProvisioner;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BusinessTypeSeeder::class, PermissionSeeder::class, SubscriptionPlanSeeder::class]);
    }

    private function makeAdmin(string $role): PlatformAdmin
    {
        return PlatformAdmin::query()->create([
            'name' => ucfirst($role),
            'email' => $role.'@example.test',
            'password' => 'AdminPassword123!',
            'role' => $role,
        ]);
    }

    private function makeBusiness(string $name, string $email): array
    {
        [$user, $business] = app(BusinessProvisioner::class)->register([
            'business_name' => $name,
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => $name.' Owner',
            'email' => $email,
            'password' => 'Password123!',
            'mobile' => '+10000000001',
            'country' => 'Testland',
            'address' => '1 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);

        $user->forceFill(['email_verified_at' => now()])->save();

        $plan = \App\Models\SubscriptionPlan::query()->where('slug', 'trial')->firstOrFail();
        $subscription = new \App\Models\Subscription([
            'subscription_plan_id' => $plan->id,
            'status' => \App\Models\Subscription::STATUS_TRIAL,
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'trial_ends_at' => now()->addDays((int) $plan->trial_days),
        ]);
        $subscription->business_id = $business->id;
        $subscription->save();

        return [$user->fresh(), $business];
    }

    public function test_super_admin_can_open_every_admin_area(): void
    {
        [$owner, $business] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        $super = $this->makeAdmin(PlatformAdmin::ROLE_SUPER_ADMIN);

        $this->actingAs($super, 'platform_admin');

        $this->get('/admin')->assertOk();
        $this->get('/admin/businesses')->assertOk()->assertSee('Alpha Shop');
        $this->get('/admin/businesses/'.$business->id)->assertOk()->assertSee('Alpha Shop');
        $this->get('/admin/plans')->assertOk()->assertSee('Subscription plans');
        $this->get('/admin/plans/create')->assertOk();
        $this->get('/admin/subscriptions')->assertOk()->assertSee('Alpha Shop');
        $this->get('/admin/payments')->assertOk();
        $this->get('/admin/payments/create')->assertOk();
        $this->get('/admin/settings')->assertOk()->assertSee('Platform settings');
        $this->get('/admin/admins')->assertOk()->assertSee('Platform administrators');
    }

    public function test_support_admin_is_limited_to_business_support_tasks(): void
    {
        [, $business] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        $support = $this->makeAdmin(PlatformAdmin::ROLE_SUPPORT_ADMIN);

        $this->actingAs($support, 'platform_admin');

        $this->get('/admin')->assertOk()->assertSee('Platform overview');
        $this->get('/admin/businesses')->assertOk()->assertSee('Alpha Shop');
        $this->get('/admin/businesses/'.$business->id)->assertOk();

        // Support can add internal notes.
        $this->patch('/admin/businesses/'.$business->id.'/notes', ['internal_notes' => 'Called the owner today.'])
            ->assertRedirect();
        $this->assertSame('Called the owner today.', $business->fresh()->internal_notes);

        // No financial or administrative areas.
        $this->get('/admin/plans')->assertForbidden();
        $this->get('/admin/subscriptions')->assertForbidden();
        $this->get('/admin/payments')->assertForbidden();
        $this->get('/admin/payments/create')->assertForbidden();
        $this->get('/admin/settings')->assertForbidden();
        $this->get('/admin/admins')->assertForbidden();
        $this->post('/admin/businesses/'.$business->id.'/suspend')->assertForbidden();
        $this->post('/admin/businesses/'.$business->id.'/activate')->assertForbidden();
    }

    public function test_support_dashboard_hides_financial_cards_and_payment_data(): void
    {
        [, $business] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        $support = $this->makeAdmin(PlatformAdmin::ROLE_SUPPORT_ADMIN);

        $this->actingAs($support, 'platform_admin')->get('/admin')
            ->assertOk()
            ->assertDontSee('Monthly recurring revenue')
            ->assertDontSee('Subscription revenue');

        $this->actingAs($support, 'platform_admin')->get('/admin/businesses/'.$business->id)
            ->assertOk()
            ->assertDontSee('Payment history');
    }

    public function test_finance_admin_manages_subscriptions_and_payments_only(): void
    {
        [, $business] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        $finance = $this->makeAdmin(PlatformAdmin::ROLE_FINANCE_ADMIN);

        $this->actingAs($finance, 'platform_admin');

        $this->get('/admin')->assertOk()->assertSee('Monthly recurring revenue');
        $this->get('/admin/businesses')->assertOk();
        $this->get('/admin/businesses/'.$business->id)->assertOk()->assertSee('Payment history');
        $this->get('/admin/subscriptions')->assertOk()->assertSee('Alpha Shop');
        $this->get('/admin/payments')->assertOk();
        $this->get('/admin/payments/create')->assertOk();

        $this->get('/admin/plans')->assertForbidden();
        $this->get('/admin/settings')->assertForbidden();
        $this->get('/admin/admins')->assertForbidden();
        $this->post('/admin/businesses/'.$business->id.'/suspend')->assertForbidden();
    }
}
