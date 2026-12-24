<?php

namespace Tests\Feature\Admin;

use App\Models\BusinessType;
use App\Models\PlatformAdmin;
use App\Models\SubscriptionPayment;
use App\Services\BusinessProvisioner;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminConfirmDialogsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BusinessTypeSeeder::class, PermissionSeeder::class, SubscriptionPlanSeeder::class]);
    }

    private function makeAdmin(string $role, string $email, string $name): PlatformAdmin
    {
        return PlatformAdmin::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => 'AdminPassword123!',
            'role' => $role,
        ]);
    }

    public function test_sensitive_admin_forms_ask_for_confirmation(): void
    {
        [$owner, $business] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Alpha Shop',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Alpha Owner',
            'email' => 'alpha@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000001',
            'country' => 'Testland',
            'address' => '1 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $owner->forceFill(['email_verified_at' => now()])->save();

        $business = \App\Models\Business::query()->where('owner_user_id', $owner->id)->firstOrFail();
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

        $super = $this->makeAdmin(PlatformAdmin::ROLE_SUPER_ADMIN, 'super@example.test', 'Super Admin');
        $this->makeAdmin(PlatformAdmin::ROLE_SUPPORT_ADMIN, 'support@example.test', 'Support One');

        SubscriptionPayment::query()->create([
            'invoice_number' => 'PAY-CONF-00001',
            'business_id' => $business->id,
            'amount' => '19.00',
            'currency' => 'USD',
            'status' => SubscriptionPayment::STATUS_PENDING,
        ]);
        SubscriptionPayment::query()->create([
            'invoice_number' => 'PAY-CONF-00002',
            'business_id' => $business->id,
            'amount' => '19.00',
            'currency' => 'USD',
            'status' => SubscriptionPayment::STATUS_PAID,
            'paid_at' => now(),
        ]);

        $this->actingAs($super, 'platform_admin');

        // Suspend business (and the shared dialog markup).
        $this->get('/admin/businesses/'.$business->id)
            ->assertOk()
            ->assertSee('id="confirm-dialog"', false)
            ->assertSee('data-confirm-accept', false)
            ->assertSee('data-confirm="Suspend Alpha Shop? Its users will lose access to the workspace until you activate it again."', false);

        // Activate business.
        $business->status = 'suspended';
        $business->save();
        $this->get('/admin/businesses/'.$business->id)
            ->assertOk()
            ->assertSee('data-confirm="Activate Alpha Shop? Its users will get access to the workspace again."', false);

        // Deactivate and reset admin.
        $this->get('/admin/admins')
            ->assertOk()
            ->assertSee('data-confirm="Deactivate Support One? They will be signed out and cannot sign in."', false)
            ->assertSee('data-confirm="Reset the password for Support One? Their current password will stop working."', false);

        // Payment status changes.
        $this->get('/admin/payments')
            ->assertOk()
            ->assertSee('data-confirm="Mark invoice PAY-CONF-00001 as paid? This records the payment as received."', false)
            ->assertSee('data-confirm="Mark invoice PAY-CONF-00001 as failed?"', false)
            ->assertSee('data-confirm="Refund invoice PAY-CONF-00002? The payment will be marked as refunded."', false);
    }

    public function test_business_layout_includes_confirmation_dialog(): void
    {
        [$owner] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Beta Shop',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Beta Owner',
            'email' => 'beta@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000002',
            'country' => 'Testland',
            'address' => '2 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $owner->forceFill(['email_verified_at' => now()])->save();

        $business = \App\Models\Business::query()->where('owner_user_id', $owner->id)->firstOrFail();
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

        $this->actingAs($owner)->get('/dashboard')
            ->assertOk()
            ->assertSee('id="confirm-dialog"', false)
            ->assertSee('data-confirm-accept', false);
    }
}
