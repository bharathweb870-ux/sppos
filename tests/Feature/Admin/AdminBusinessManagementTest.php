<?php

namespace Tests\Feature\Admin;

use App\Models\Business;
use App\Models\BusinessType;
use App\Models\PlatformAdmin;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Services\BusinessProvisioner;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminBusinessManagementTest extends TestCase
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
            'name' => 'Admin '.$role,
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

    public function test_dashboard_statistics_are_calculated_from_real_data(): void
    {
        [, $alpha] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        [, $beta] = $this->makeBusiness('Beta Shop', 'beta@example.test');
        [, $gamma] = $this->makeBusiness('Gamma Shop', 'gamma@example.test');

        // Alpha moves to an active paid Starter plan with one paid and one pending payment.
        $starter = SubscriptionPlan::query()->where('slug', 'starter')->firstOrFail();
        $alphaSubscription = Subscription::query()->withoutGlobalScope('business')
            ->where('business_id', $alpha->id)->firstOrFail();
        $alphaSubscription->subscription_plan_id = $starter->id;
        $alphaSubscription->status = Subscription::STATUS_ACTIVE;
        $alphaSubscription->trial_ends_at = null;
        $alphaSubscription->ends_at = now()->addMonth();
        $alphaSubscription->save();

        SubscriptionPayment::query()->create([
            'invoice_number' => 'PAY-TEST-00001',
            'business_id' => $alpha->id,
            'subscription_id' => $alphaSubscription->id,
            'plan_id' => $starter->id,
            'amount' => '19.00',
            'currency' => 'USD',
            'status' => SubscriptionPayment::STATUS_PAID,
            'paid_at' => now(),
        ]);

        SubscriptionPayment::query()->create([
            'invoice_number' => 'PAY-TEST-00002',
            'business_id' => $alpha->id,
            'subscription_id' => $alphaSubscription->id,
            'plan_id' => $starter->id,
            'amount' => '5.00',
            'currency' => 'USD',
            'status' => SubscriptionPayment::STATUS_PENDING,
        ]);

        // Gamma is suspended.
        $gamma->status = 'suspended';
        $gamma->suspended_at = now();
        $gamma->save();

        $super = $this->makeAdmin();
        $response = $this->actingAs($super, 'platform_admin')->get('/admin');

        $response->assertOk();
        $stats = $response->viewData('stats');

        $this->assertSame(3, $stats['total_businesses']);
        $this->assertSame(2, $stats['active_businesses']);
        $this->assertSame(1, $stats['suspended_businesses']);
        $this->assertSame(2, $stats['trial_businesses']); // Bob's beta + gamma?
        $this->assertSame(3, $stats['total_users']);
        $this->assertSame(3, $stats['total_branches']);
        $this->assertEquals(19.0, $stats['mrr']);
        $this->assertEquals(19.0, $stats['subscription_revenue']);
        $this->assertSame(1, $stats['pending_payments_count']);
        $this->assertEquals(5.0, $stats['pending_payments_amount']);
        $this->assertSame(3, $stats['new_registrations']);
    }

    public function test_business_list_search_and_filters(): void
    {
        [, $alpha] = $this->makeBusiness('Alpha Groceries', 'alpha@example.test');
        [, $beta] = $this->makeBusiness('Beta Bistro', 'beta@example.test');

        $beta->status = 'suspended';
        $beta->save();

        $super = $this->makeAdmin();
        $this->actingAs($super, 'platform_admin');

        $search = $this->get('/admin/businesses?search=Alpha');
        $search->assertOk()->assertSee('Alpha Groceries')->assertDontSee('Beta Bistro');

        $status = $this->get('/admin/businesses?status=suspended');
        $status->assertOk()->assertSee('Beta Bistro')->assertDontSee('Alpha Groceries');

        $typeId = BusinessType::query()->firstOrFail()->id;
        $planId = SubscriptionPlan::query()->where('slug', 'trial')->firstOrFail()->id;
        $filtered = $this->get('/admin/businesses?type='.$typeId.'&plan='.$planId.'&from='.now()->toDateString().'&to='.now()->toDateString());
        $filtered->assertOk()->assertSee('Alpha Groceries')->assertSee('Beta Bistro');

        $future = $this->get('/admin/businesses?from='.now()->addDay()->toDateString());
        $future->assertOk()->assertDontSee('Alpha Groceries');
    }

    public function test_super_admin_can_suspend_and_activate_business(): void
    {
        [$owner, $business] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        $super = $this->makeAdmin();

        $this->actingAs($super, 'platform_admin')
            ->post('/admin/businesses/'.$business->id.'/suspend', ['reason' => 'Unpaid invoice'])
            ->assertRedirect();

        $business->refresh();
        $this->assertSame('suspended', $business->status);
        $this->assertNotNull($business->suspended_at);
        $this->assertSame('Unpaid invoice', $business->suspension_reason);

        // The owner of a suspended business cannot use the workspace.
        $this->actingAs($owner)->get('/dashboard')->assertRedirect(route('businesses.choose'));

        $this->actingAs($super, 'platform_admin')
            ->post('/admin/businesses/'.$business->id.'/activate')
            ->assertRedirect();

        $business->refresh();
        $this->assertSame('active', $business->status);
        $this->assertNull($business->suspended_at);
        $this->assertNull($business->suspension_reason);

        $this->actingAs($owner)->get('/dashboard')->assertOk()->assertSee('Alpha Shop');
    }

    public function test_internal_notes_are_saved_and_shown_to_admins(): void
    {
        [, $business] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        $super = $this->makeAdmin();

        $this->actingAs($super, 'platform_admin')
            ->patch('/admin/businesses/'.$business->id.'/notes', ['internal_notes' => 'VIP customer, call before renewal.'])
            ->assertRedirect();

        $this->assertSame('VIP customer, call before renewal.', $business->fresh()->internal_notes);

        $this->actingAs($super, 'platform_admin')
            ->get('/admin/businesses/'.$business->id)
            ->assertOk()
            ->assertSee('VIP customer, call before renewal.');
    }

    public function test_business_profile_does_not_show_payment_history_to_support(): void
    {
        [, $business] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        $subscription = Subscription::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->firstOrFail();

        SubscriptionPayment::query()->create([
            'invoice_number' => 'PAY-SECRET-00001',
            'business_id' => $business->id,
            'subscription_id' => $subscription->id,
            'amount' => '19.00',
            'currency' => 'USD',
            'status' => SubscriptionPayment::STATUS_PAID,
            'paid_at' => now(),
        ]);

        $support = $this->makeAdmin(PlatformAdmin::ROLE_SUPPORT_ADMIN);
        $finance = $this->makeAdmin(PlatformAdmin::ROLE_FINANCE_ADMIN);

        $this->actingAs($support, 'platform_admin')
            ->get('/admin/businesses/'.$business->id)
            ->assertOk()
            ->assertDontSee('PAY-SECRET-00001');

        $this->actingAs($finance, 'platform_admin')
            ->get('/admin/businesses/'.$business->id)
            ->assertOk()
            ->assertSee('PAY-SECRET-00001');
    }
}
