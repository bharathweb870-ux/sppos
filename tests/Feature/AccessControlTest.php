<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessType;
use App\Models\Branch;
use App\Models\BranchUserAccess;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Services\BusinessProvisioner;
use App\Tenancy\TenantContext;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Business $business;

    private Branch $mainBranch;

    private Branch $secondBranch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BusinessTypeSeeder::class, PermissionSeeder::class, SubscriptionPlanSeeder::class]);

        [$this->owner, $this->business] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Access Shop',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Access Owner',
            'email' => 'access@example.test',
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

        $this->mainBranch = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('code', 'MAIN')->firstOrFail();

        $second = new Branch(['name' => 'Second Branch', 'code' => 'BR2', 'is_default' => false, 'is_active' => true]);
        $second->business_id = $this->business->id;
        $second->save();
        $this->secondBranch = $second;
    }

    /**
     * @param  array<int, Branch>  $branches
     * @param  array<int, string>  $roleSlugs
     */
    private function addStaff(string $email, array $roleSlugs, array $branches): User
    {
        $user = User::factory()->create(['email' => $email]);

        $membership = new BusinessMembership(['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        $membership->business_id = $this->business->id;
        $membership->save();

        foreach ($roleSlugs as $slug) {
            $role = Role::query()->withoutGlobalScope('business')
                ->where('business_id', $this->business->id)->where('slug', $slug)->firstOrFail();

            $userRole = new UserRole(['user_id' => $user->id, 'role_id' => $role->id]);
            $userRole->business_id = $this->business->id;
            $userRole->save();
        }

        foreach ($branches as $branch) {
            $access = new BranchUserAccess(['user_id' => $user->id, 'branch_id' => $branch->id]);
            $access->business_id = $this->business->id;
            $access->save();
        }

        return $user->fresh();
    }

    public function test_owner_has_all_permissions_and_all_branches(): void
    {
        $this->actingAs($this->owner)->get('/dashboard')->assertOk()->assertSee('All branches');

        $context = app(TenantContext::class);
        $this->assertTrue($context->isOwner());
        $this->assertFalse($context->hasBranchRestriction());
        $this->assertTrue($context->canAccessBranch($this->secondBranch->id));
        $this->assertCount(Permission::query()->count(), $context->permissionSlugs());
        $this->assertTrue(Gate::forUser($this->owner)->allows('roles.assign'));
    }

    public function test_cashier_permissions_follow_role_and_branch_assignment(): void
    {
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch]);

        $this->actingAs($cashier)->get('/dashboard')
            ->assertRedirect(route('cash.index'));

        $this->actingAs($cashier)->get('/cash-registers')
            ->assertOk()
            ->assertSee('Main Branch')
            ->assertDontSee('Second Branch');

        $context = app(TenantContext::class);
        $this->assertFalse($context->isOwner());
        $this->assertTrue($context->hasBranchRestriction());
        $this->assertTrue($context->canAccessBranch($this->mainBranch->id));
        $this->assertFalse($context->canAccessBranch($this->secondBranch->id));

        $this->assertTrue($context->hasPermission('sales.create'));
        $this->assertFalse($context->hasPermission('sales.refund'));
        $this->assertFalse($context->hasPermission('settings.manage'));

        $this->assertTrue(Gate::forUser($cashier)->allows('sales.create'));
        $this->assertFalse(Gate::forUser($cashier)->allows('sales.refund'));
        $this->assertFalse(Gate::forUser($cashier)->allows('settings.manage'));
    }

    public function test_staff_without_branch_assignment_cannot_reach_any_branch(): void
    {
        $cashier = $this->addStaff('no-branch@example.test', ['cashier'], []);

        $this->actingAs($cashier)->get('/dashboard')->assertRedirect(route('cash.index'));
        $this->actingAs($cashier)->get('/cash-registers')->assertOk();

        $context = app(TenantContext::class);
        $this->assertTrue($context->hasBranchRestriction());
        $this->assertFalse($context->canAccessBranch($this->mainBranch->id));
        $this->assertFalse($context->canAccessBranch($this->secondBranch->id));
    }

    public function test_custom_role_restricts_permissions_to_selected_list(): void
    {
        $role = new Role([
            'name' => 'Stock Viewer',
            'slug' => 'stock_viewer',
            'description' => 'Can only view products.',
            'is_system' => false,
        ]);
        $role->business_id = $this->business->id;
        $role->save();
        $role->permissions()->sync([Permission::query()->where('slug', 'products.view')->value('id')]);

        $user = $this->addStaff('viewer@example.test', ['stock_viewer'], [$this->mainBranch]);

        $this->actingAs($user)->get('/dashboard')->assertOk();

        $context = app(TenantContext::class);
        $this->assertTrue($context->hasPermission('products.view'));
        $this->assertFalse($context->hasPermission('products.create'));
        $this->assertFalse($context->hasPermission('sales.create'));
        $this->assertTrue(Gate::forUser($user)->allows('products.view'));
        $this->assertFalse(Gate::forUser($user)->allows('products.create'));
    }

    public function test_multiple_roles_merge_permissions(): void
    {
        $user = $this->addStaff('multi@example.test', ['cashier', 'accountant'], [$this->mainBranch]);

        $this->actingAs($user)->get('/dashboard')->assertOk();

        $context = app(TenantContext::class);
        $this->assertTrue($context->hasPermission('sales.create'));
        $this->assertTrue($context->hasPermission('finance.approve'));
        $this->assertFalse($context->hasPermission('roles.assign'));
    }

    public function test_inactive_membership_is_blocked(): void
    {
        $cashier = $this->addStaff('inactive@example.test', ['cashier'], [$this->mainBranch]);

        BusinessMembership::query()
            ->where('business_id', $this->business->id)
            ->where('user_id', $cashier->id)
            ->update(['status' => 'inactive']);

        $this->actingAs($cashier)->get('/dashboard')->assertRedirect(route('businesses.choose'));
        $this->assertNull(session('current_business_id'));
    }

    public function test_suspended_business_is_blocked(): void
    {
        // status is guarded against mass assignment on purpose.
        $this->business->status = 'suspended';
        $this->business->save();

        $this->actingAs($this->owner)->get('/dashboard')->assertRedirect(route('businesses.choose'));
        $this->assertNull(session('current_business_id'));
    }

    public function test_user_without_membership_is_sent_to_chooser(): void
    {
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get('/dashboard')->assertRedirect(route('businesses.choose'));
    }
}
