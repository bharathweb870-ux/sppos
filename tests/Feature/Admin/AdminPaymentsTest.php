<?php

namespace Tests\Feature\Admin;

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

class AdminPaymentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BusinessTypeSeeder::class, PermissionSeeder::class, SubscriptionPlanSeeder::class]);
    }

    private function makeAdmin(string $role = PlatformAdmin::ROLE_FINANCE_ADMIN): PlatformAdmin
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

    public function test_finance_admin_can_record_pending_and_paid_payments(): void
    {
        [, $business] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        $subscription = Subscription::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->firstOrFail();
        $finance = $this->makeAdmin();

        $this->actingAs($finance, 'platform_admin')->post('/admin/payments', [
            'business_id' => $business->id,
            'subscription_id' => $subscription->id,
            'plan_id' => '',
            'amount' => '19.00',
            'currency' => 'usd',
            'status' => 'pending',
            'method' => 'bank_transfer',
            'period_start' => now()->toDateString(),
            'period_end' => now()->addMonth()->toDateString(),
            'reference' => 'REF-1',
        ])->assertRedirect(route('admin.payments.index'));

        $first = SubscriptionPayment::query()->firstOrFail();
        $this->assertStringStartsWith('PAY-'.now()->format('Y').'-', $first->invoice_number);
        $this->assertSame($business->id, (int) $first->business_id);
        $this->assertSame((int) $subscription->subscription_plan_id, (int) $first->plan_id); // taken from the subscription
        $this->assertSame('USD', $first->currency);
        $this->assertSame('pending', $first->status);
        $this->assertNull($first->paid_at);
        $this->assertSame($finance->id, (int) $first->recorded_by);

        $this->actingAs($finance, 'platform_admin')->post('/admin/payments', [
            'business_id' => $business->id,
            'amount' => '19.00',
            'currency' => 'USD',
            'status' => 'paid',
            'method' => 'cash',
        ])->assertRedirect(route('admin.payments.index'));

        $second = SubscriptionPayment::query()->where('id', '!=', $first->id)->firstOrFail();
        $this->assertSame('paid', $second->status);
        $this->assertNotNull($second->paid_at);
        $this->assertNotSame($first->invoice_number, $second->invoice_number);
    }

    public function test_payment_validation_rejects_wrong_business_subscription_and_bad_input(): void
    {
        [, $businessA] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        [, $businessB] = $this->makeBusiness('Beta Shop', 'beta@example.test');
        $subscriptionOfB = Subscription::query()->withoutGlobalScope('business')
            ->where('business_id', $businessB->id)->firstOrFail();
        $finance = $this->makeAdmin();

        $this->actingAs($finance, 'platform_admin')->from('/admin/payments/create')->post('/admin/payments', [
            'business_id' => $businessA->id,
            'subscription_id' => $subscriptionOfB->id,
            'amount' => '10',
            'currency' => 'USD',
            'status' => 'pending',
        ])->assertSessionHasErrors('subscription_id');

        $this->actingAs($finance, 'platform_admin')->from('/admin/payments/create')->post('/admin/payments', [
            'business_id' => $businessA->id,
            'amount' => '',
            'currency' => 'usd1',
            'status' => 'refunded',
            'method' => 'crypto',
            'period_start' => now()->toDateString(),
            'period_end' => now()->subDay()->toDateString(),
        ])->assertSessionHasErrors(['amount', 'currency', 'status', 'method', 'period_end']);

        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_payment_status_transitions_are_enforced(): void
    {
        [, $business] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        $finance = $this->makeAdmin();

        $payment = SubscriptionPayment::query()->create([
            'invoice_number' => 'PAY-TEST-00001',
            'business_id' => $business->id,
            'amount' => '19.00',
            'currency' => 'USD',
            'status' => SubscriptionPayment::STATUS_PENDING,
        ]);

        $this->actingAs($finance, 'platform_admin')->post('/admin/payments/'.$payment->id.'/status', ['status' => 'paid'])
            ->assertRedirect();
        $payment->refresh();
        $this->assertSame('paid', $payment->status);
        $this->assertNotNull($payment->paid_at);

        $this->actingAs($finance, 'platform_admin')->post('/admin/payments/'.$payment->id.'/status', ['status' => 'refunded'])
            ->assertRedirect();
        $payment->refresh();
        $this->assertSame('refunded', $payment->status);
        $this->assertNotNull($payment->refunded_at);

        // Refunded cannot go back to paid.
        $this->actingAs($finance, 'platform_admin')->from('/admin/payments')
            ->post('/admin/payments/'.$payment->id.'/status', ['status' => 'paid'])
            ->assertSessionHasErrors('status');
        $this->assertSame('refunded', $payment->fresh()->status);

        // Pending cannot jump straight to refunded.
        $pending = SubscriptionPayment::query()->create([
            'invoice_number' => 'PAY-TEST-00002',
            'business_id' => $business->id,
            'amount' => '5.00',
            'currency' => 'USD',
            'status' => SubscriptionPayment::STATUS_PENDING,
        ]);

        $this->actingAs($finance, 'platform_admin')->from('/admin/payments')
            ->post('/admin/payments/'.$pending->id.'/status', ['status' => 'refunded'])
            ->assertSessionHasErrors('status');
        $this->assertSame('pending', $pending->fresh()->status);
    }

    public function test_payments_list_supports_search_and_status_filters(): void
    {
        [, $business] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        $finance = $this->makeAdmin();

        SubscriptionPayment::query()->create([
            'invoice_number' => 'PAY-FILTER-00001',
            'business_id' => $business->id,
            'amount' => '19.00',
            'currency' => 'USD',
            'status' => SubscriptionPayment::STATUS_PAID,
            'paid_at' => now(),
        ]);

        $this->actingAs($finance, 'platform_admin')->get('/admin/payments?search=PAY-FILTER')
            ->assertOk()
            ->assertSee('PAY-FILTER-00001')
            ->assertSee('Alpha Shop');

        $this->actingAs($finance, 'platform_admin')->get('/admin/payments?status=pending')
            ->assertOk()
            ->assertDontSee('PAY-FILTER-00001');
    }

    public function test_support_admin_cannot_access_payments(): void
    {
        [, $business] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        $payment = SubscriptionPayment::query()->create([
            'invoice_number' => 'PAY-SEC-00001',
            'business_id' => $business->id,
            'amount' => '19.00',
            'currency' => 'USD',
            'status' => SubscriptionPayment::STATUS_PENDING,
        ]);
        $support = $this->makeAdmin(PlatformAdmin::ROLE_SUPPORT_ADMIN);

        $this->actingAs($support, 'platform_admin')->get('/admin/payments')->assertForbidden();
        $this->actingAs($support, 'platform_admin')->get('/admin/payments/create')->assertForbidden();
        $this->actingAs($support, 'platform_admin')->post('/admin/payments', [])->assertForbidden();
        $this->actingAs($support, 'platform_admin')->post('/admin/payments/'.$payment->id.'/status', ['status' => 'paid'])->assertForbidden();

        $this->assertSame('pending', $payment->fresh()->status);
    }
}
