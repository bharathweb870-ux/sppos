<?php

namespace Tests\Feature\Admin;

use App\Models\BusinessType;
use App\Models\PlatformAdmin;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Services\BusinessProvisioner;
use App\Services\PlanEntitlements;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPlansAndSubscriptionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BusinessTypeSeeder::class, PermissionSeeder::class, SubscriptionPlanSeeder::class]);
    }

    private function makeAdmin(string $role = PlatformAdmin::ROLE_SUPER_ADMIN): PlatformAdmin
    {
        return PlatformAdmin::query()->create([
            'name' => 'Admin',
            'email' => $role.'-'.uniqid().'@example.test',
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

    public function test_super_admin_can_create_a_plan(): void
    {
        $super = $this->makeAdmin();

        $this->actingAs($super, 'platform_admin')->post('/admin/plans', [
            'name' => 'Enterprise',
            'slug' => 'enterprise',
            'description' => 'Large chains',
            'monthly_price' => '199',
            'annual_price' => '1990',
            'trial_days' => '30',
            'max_branches' => '50',
            'max_employees' => '',
            'max_products' => '',
            'features' => 'pos, inventory , reports, pos',
            'is_active' => '1',
        ])->assertRedirect(route('admin.plans.index'));

        $plan = SubscriptionPlan::query()->where('slug', 'enterprise')->firstOrFail();
        $this->assertSame('Enterprise', $plan->name);
        $this->assertSame('199.00', $plan->monthly_price);
        $this->assertSame('1990.00', $plan->annual_price);
        $this->assertSame(30, (int) $plan->trial_days);
        $this->assertSame(50, (int) $plan->max_branches);
        $this->assertNull($plan->max_employees);
        $this->assertNull($plan->max_products);
        $this->assertSame(['pos', 'inventory', 'reports'], $plan->features);
        $this->assertTrue($plan->is_active);
    }

    public function test_plan_validation_rejects_bad_input(): void
    {
        $super = $this->makeAdmin();

        $this->actingAs($super, 'platform_admin')->from('/admin/plans/create')->post('/admin/plans', [
            'name' => '',
            'slug' => 'trial',
            'monthly_price' => '-5',
            'annual_price' => '-1',
            'trial_days' => '999',
        ])->assertSessionHasErrors(['name', 'slug', 'monthly_price', 'annual_price', 'trial_days']);

        $this->assertDatabaseCount('subscription_plans', 3);
    }

    public function test_super_admin_can_update_a_plan(): void
    {
        $super = $this->makeAdmin();
        $plan = SubscriptionPlan::query()->where('slug', 'starter')->firstOrFail();

        $this->actingAs($super, 'platform_admin')->put('/admin/plans/'.$plan->id, [
            'name' => 'Starter Plus',
            'slug' => 'starter',
            'monthly_price' => '25',
            'annual_price' => '250',
            'trial_days' => '14',
            'max_branches' => '3',
            'max_employees' => '15',
            'max_products' => '5000',
            'features' => 'pos, reports',
        ])->assertRedirect(route('admin.plans.index'));

        $plan->refresh();
        $this->assertSame('Starter Plus', $plan->name);
        $this->assertSame('25.00', $plan->monthly_price);
        $this->assertSame(3, (int) $plan->max_branches);
        $this->assertFalse($plan->is_active);
    }

    public function test_finance_admin_cannot_manage_plans(): void
    {
        $finance = $this->makeAdmin(PlatformAdmin::ROLE_FINANCE_ADMIN);
        $plan = SubscriptionPlan::query()->where('slug', 'starter')->firstOrFail();

        $this->actingAs($finance, 'platform_admin')->get('/admin/plans/create')->assertForbidden();
        $this->actingAs($finance, 'platform_admin')->post('/admin/plans', [])->assertForbidden();
        $this->actingAs($finance, 'platform_admin')->put('/admin/plans/'.$plan->id, [])->assertForbidden();
    }

    public function test_subscriptions_can_be_listed_filtered_and_managed(): void
    {
        [, $business] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        $subscription = Subscription::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->firstOrFail();
        $starter = SubscriptionPlan::query()->where('slug', 'starter')->firstOrFail();

        $finance = $this->makeAdmin(PlatformAdmin::ROLE_FINANCE_ADMIN);

        $this->actingAs($finance, 'platform_admin')->get('/admin/subscriptions?status=trial&search=Alpha')
            ->assertOk()
            ->assertSee('Alpha Shop');

        $this->actingAs($finance, 'platform_admin')->get('/admin/subscriptions?status=active')
            ->assertOk()
            ->assertDontSee('Alpha Shop');

        $this->actingAs($finance, 'platform_admin')->get('/admin/subscriptions/'.$subscription->id.'/edit')
            ->assertOk()
            ->assertSee('Manage subscription');

        $this->actingAs($finance, 'platform_admin')->put('/admin/subscriptions/'.$subscription->id, [
            'subscription_plan_id' => $starter->id,
            'status' => Subscription::STATUS_ACTIVE,
            'billing_cycle' => 'annual',
            'starts_at' => now()->toDateString(),
            'trial_ends_at' => '',
            'ends_at' => now()->addYear()->toDateString(),
        ])->assertRedirect(route('admin.subscriptions.index'));

        $subscription->refresh();
        $this->assertSame($starter->id, (int) $subscription->subscription_plan_id);
        $this->assertSame(Subscription::STATUS_ACTIVE, $subscription->status);
        $this->assertSame('annual', $subscription->billing_cycle);
        $this->assertNull($subscription->trial_ends_at);
        $this->assertNotNull($subscription->ends_at);

        // The new plan limits apply to the business.
        $entitlements = app(PlanEntitlements::class);
        $this->assertSame(2000, $entitlements->productLimit($business));
        $this->assertTrue($entitlements->isEntitled($business));
    }

    public function test_subscription_update_rejects_invalid_status(): void
    {
        [, $business] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        $subscription = Subscription::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->firstOrFail();
        $super = $this->makeAdmin();

        $this->actingAs($super, 'platform_admin')->from('/admin/subscriptions/'.$subscription->id.'/edit')
            ->put('/admin/subscriptions/'.$subscription->id, [
                'subscription_plan_id' => $subscription->subscription_plan_id,
                'status' => 'bogus',
                'billing_cycle' => 'weekly',
            ])->assertSessionHasErrors(['status', 'billing_cycle']);

        $this->assertSame(Subscription::STATUS_TRIAL, $subscription->fresh()->status);
    }
}
