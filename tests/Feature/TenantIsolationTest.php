<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessSetting;
use App\Models\BusinessType;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Services\BusinessProvisioner;
use App\Tenancy\TenantContext;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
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

    private function contextFor(User $user, Business $business, array $permissions = ['products.view']): TenantContext
    {
        $membership = BusinessMembership::query()
            ->where('business_id', $business->id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $context = app(TenantContext::class);
        $context->set($business, $membership, $permissions, null);

        return $context;
    }

    public function test_business_a_user_cannot_switch_to_business_b(): void
    {
        [$ownerA, $businessA] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        [, $businessB] = $this->makeBusiness('Beta Shop', 'beta@example.test');

        $this->actingAs($ownerA)->get('/dashboard')->assertOk();
        $this->assertSame($businessA->id, session('current_business_id'));

        $this->actingAs($ownerA)->post(route('businesses.switch', $businessB))
            ->assertForbidden();

        $this->assertSame($businessA->id, session('current_business_id'));
    }

    public function test_forged_session_business_id_falls_back_to_own_business(): void
    {
        [$ownerA, $businessA] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        [, $businessB] = $this->makeBusiness('Beta Shop', 'beta@example.test');

        $this->actingAs($ownerA)
            ->withSession(['current_business_id' => $businessB->id])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Alpha Shop')
            ->assertDontSee('Beta Shop');

        $this->assertSame($businessA->id, session('current_business_id'));
    }

    public function test_business_id_in_request_input_is_ignored(): void
    {
        [$ownerA, $businessA] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        [, $businessB] = $this->makeBusiness('Beta Shop', 'beta@example.test');

        $this->actingAs($ownerA)
            ->withSession(['current_business_id' => $businessA->id])
            ->get('/dashboard?business_id='.$businessB->id.'&branch_id=999')
            ->assertOk()
            ->assertSee('Alpha Shop')
            ->assertDontSee('Beta Shop');
    }

    public function test_tenant_queries_only_return_current_tenant_records(): void
    {
        [$ownerA, $businessA] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        $this->makeBusiness('Beta Shop', 'beta@example.test');

        $this->contextFor($ownerA, $businessA);

        $this->assertSame(2, Branch::query()->withoutGlobalScope('business')->count());
        $this->assertSame(1, Branch::query()->count());
        $this->assertSame(
            [$businessA->id],
            Branch::query()->pluck('business_id')->unique()->values()->all()
        );

        $this->assertSame(
            count(config('roles.templates')),
            Role::query()->count()
        );
        $this->assertSame(
            [$businessA->id],
            Role::query()->pluck('business_id')->unique()->values()->all()
        );

        $this->assertSame($businessA->id, BusinessSetting::query()->firstOrFail()->business_id);
        $this->assertNull(Branch::query()->where('business_id', '!=', $businessA->id)->first());
    }

    public function test_supplied_business_id_is_ignored_on_create(): void
    {
        [$ownerA, $businessA] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        [, $businessB] = $this->makeBusiness('Beta Shop', 'beta@example.test');

        $this->contextFor($ownerA, $businessA);

        $branch = Branch::query()->create([
            'name' => 'Injected Branch',
            'code' => 'INJ',
            'business_id' => $businessB->id,
        ]);

        $this->assertSame($businessA->id, $branch->fresh()->business_id);
    }

    public function test_tenant_of_a_record_cannot_be_changed(): void
    {
        [$ownerA, $businessA] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        [, $businessB] = $this->makeBusiness('Beta Shop', 'beta@example.test');

        $this->contextFor($ownerA, $businessA);

        $branch = Branch::query()->firstOrFail();
        $branch->business_id = $businessB->id;

        $this->expectException(\RuntimeException::class);
        $branch->save();
    }

    public function test_database_blocks_cross_tenant_role_assignment(): void
    {
        [$ownerA, $businessA] = $this->makeBusiness('Alpha Shop', 'alpha@example.test');
        [, $businessB] = $this->makeBusiness('Beta Shop', 'beta@example.test');

        $roleFromB = Role::query()->withoutGlobalScope('business')
            ->where('business_id', $businessB->id)
            ->firstOrFail();

        $this->expectException(QueryException::class);

        \Illuminate\Support\Facades\DB::table('user_roles')->insert([
            'business_id' => $businessA->id,
            'user_id' => $ownerA->id,
            'role_id' => $roleFromB->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_tenant_context_is_empty_for_guest_requests(): void
    {
        $this->makeBusiness('Alpha Shop', 'alpha@example.test');

        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertFalse(app(TenantContext::class)->isSet());
    }
}
