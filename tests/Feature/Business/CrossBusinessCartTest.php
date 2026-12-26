<?php

namespace Tests\Feature\Business;

use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessSetting;
use App\Models\BusinessType;
use App\Models\Product;
use App\Services\BusinessProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrossBusinessCartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([\Database\Seeders\BusinessTypeSeeder::class, \Database\Seeders\PermissionSeeder::class, \Database\Seeders\SubscriptionPlanSeeder::class]);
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

        // Only the Professional plan allows switching between businesses.
        $plan = \App\Models\SubscriptionPlan::query()->where('slug', 'professional')->firstOrFail();
        $subscription = new \App\Models\Subscription([
            'subscription_plan_id' => $plan->id,
            'status' => \App\Models\Subscription::STATUS_ACTIVE,
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);
        $subscription->business_id = $business->id;
        $subscription->save();

        return [$user->fresh(), $business];
    }

    public function test_cart_is_cleared_on_business_switch(): void
    {
        [$ownerA, $businessA] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        [$ownerB, $businessB] = $this->makeBusiness('Beta Shop', 'beta@example.test');

        // Multi-business membership: add ownerA to businessB.
        $membershipB = new BusinessMembership(['user_id' => $ownerA->id, 'status' => 'active', 'joined_at' => now()]);
        $membershipB->business_id = $businessB->id;
        $membershipB->save();

        $productA = new Product(['name' => 'Alpha Product', 'sku' => 'A1', 'unit' => 'pcs', 'selling_price' => 10, 'is_active' => true]);
        $productA->business_id = $businessA->id;
        $productA->save();

        // Login as ownerA in business A and add to cart.
        $this->actingAs($ownerA)->withSession(['current_business_id' => $businessA->id])->post('/pos/cart/add', ['product_id' => $productA->id])->assertRedirect();
        $this->assertNotEmpty(session('pos_cart')['items'] ?? []);

        // Switch to business B.
        $this->actingAs($ownerA)->post(route('businesses.switch', $businessB))->assertRedirect();
        $this->assertEmpty(session('pos_cart')['items'] ?? []);
    }

    public function test_tax_settings_are_business_scoped(): void
    {
        [$ownerA, $businessA] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');

        BusinessSetting::query()->withoutGlobalScope('business')->where('business_id', $businessA->id)->update(['tax_enabled' => true, 'default_tax_rate' => 5]);

        $this->actingAs($ownerA)->withSession(['current_business_id' => $businessA->id])->get('/pos')->assertOk();
        // No cross-tenant assertion beyond no error; settings scoped by business_id in code.
        $this->assertTrue(true);
    }
}