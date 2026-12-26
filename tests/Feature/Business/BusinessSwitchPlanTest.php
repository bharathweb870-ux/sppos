<?php

namespace Tests\Feature\Business;

use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessType;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\BusinessProvisioner;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessSwitchPlanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BusinessTypeSeeder::class, PermissionSeeder::class, SubscriptionPlanSeeder::class]);
    }

    /**
     * @return array{0: User, 1: Business}
     */
    private function makeBusiness(string $name, string $email, string $planSlug): array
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

        $plan = SubscriptionPlan::query()->where('slug', $planSlug)->firstOrFail();
        $subscription = new Subscription([
            'subscription_plan_id' => $plan->id,
            'status' => Subscription::STATUS_ACTIVE,
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);
        $subscription->business_id = $business->id;
        $subscription->save();

        return [$user->fresh(), $business];
    }

    private function addMembership(User $user, Business $business): void
    {
        $membership = new BusinessMembership([
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $membership->business_id = $business->id;
        $membership->save();
    }

    public function test_free_and_starter_businesses_cannot_switch_business(): void
    {
        foreach (['trial', 'starter'] as $slug) {
            [$owner, $businessA] = $this->makeBusiness('Alpha '.$slug, $slug.'-alpha@example.test', $slug);
            [, $businessB] = $this->makeBusiness('Beta '.$slug, $slug.'-beta@example.test', $slug);
            $this->addMembership($owner, $businessB);

            $this->actingAs($owner)->withSession(['current_business_id' => $businessA->id])
                ->get('/businesses')
                ->assertRedirect(route('subscription.upgrade', ['feature' => 'multi_business']));

            $this->actingAs($owner)->withSession(['current_business_id' => $businessA->id])
                ->post(route('businesses.switch', $businessB))
                ->assertForbidden();

            $this->assertSame($businessA->id, session('current_business_id'));

            $this->actingAs($owner)->withSession(['current_business_id' => $businessA->id])
                ->get('/dashboard')
                ->assertOk()
                ->assertDontSee('Switch business');
        }
    }

    public function test_professional_business_can_switch_business(): void
    {
        [$owner, $businessA] = $this->makeBusiness('Alpha Pro', 'pro-alpha@example.test', 'professional');
        [, $businessB] = $this->makeBusiness('Beta Pro', 'pro-beta@example.test', 'professional');
        $this->addMembership($owner, $businessB);

        $this->actingAs($owner)->withSession(['current_business_id' => $businessA->id])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Switch business');

        $this->actingAs($owner)->withSession(['current_business_id' => $businessA->id])
            ->get('/businesses')
            ->assertOk()
            ->assertSee('Alpha Pro')
            ->assertSee('Beta Pro');

        $this->actingAs($owner)->withSession(['current_business_id' => $businessA->id])
            ->post(route('businesses.switch', $businessB))
            ->assertRedirect();

        $this->assertSame($businessB->id, session('current_business_id'));
    }
}
