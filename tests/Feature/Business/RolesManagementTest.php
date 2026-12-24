<?php

namespace Tests\Feature\Business;

use App\Models\Branch;
use App\Models\BranchUserAccess;
use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessType;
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

class RolesManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Business $business;

    private Branch $mainBranch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BusinessTypeSeeder::class, PermissionSeeder::class, SubscriptionPlanSeeder::class]);

        [$this->owner, $this->business] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Roles Biz',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Roles Owner',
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

        $this->mainBranch = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('code', 'MAIN')->firstOrFail();
    }

    private function role(string $slug): Role
    {
        return Role::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('slug', $slug)->firstOrFail();
    }

    private function addStaff(string $email, string $roleSlug): User
    {
        $user = User::factory()->create(['email' => $email, 'email_verified_at' => now()]);

        $membership = new BusinessMembership(['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        $membership->business_id = $this->business->id;
        $membership->save();

        $userRole = new UserRole(['user_id' => $user->id, 'role_id' => $this->role($roleSlug)->id]);
        $userRole->business_id = $this->business->id;
        $userRole->save();

        $access = new BranchUserAccess(['user_id' => $user->id, 'branch_id' => $this->mainBranch->id]);
        $access->business_id = $this->business->id;
        $access->save();

        return $user->fresh();
    }

    public function test_owner_can_list_and_create_custom_role(): void
    {
        $this->actingAs($this->owner)->get('/roles')
            ->assertOk()
            ->assertSee('Business Owner')
            ->assertSee('Cashier')
            ->assertSee('New role');

        $this->actingAs($this->owner)->get('/roles/create')
            ->assertOk()
            ->assertSee('Permissions');

        $this->actingAs($this->owner)->post('/roles', [
            'name' => 'Stock Clerk',
            'description' => 'Checks and counts stock.',
            'permissions' => ['products.view', 'inventory.view', 'inventory.adjust'],
        ])->assertRedirect(route('roles.index'));

        $role = Role::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('name', 'Stock Clerk')->firstOrFail();
        $this->assertFalse($role->is_system);
        $this->assertSame('stock-clerk', $role->slug);
        $this->assertEqualsCanonicalizing(
            ['products.view', 'inventory.view', 'inventory.adjust'],
            $role->permissions()->pluck('slug')->all()
        );
    }

    public function test_role_creation_validation(): void
    {
        $this->actingAs($this->owner)->from('/roles/create')->post('/roles', [
            'name' => '',
            'permissions' => [],
        ])->assertSessionHasErrors(['name', 'permissions']);

        $this->actingAs($this->owner)->from('/roles/create')->post('/roles', [
            'name' => 'Cashier',
            'permissions' => ['fake.permission'],
        ])->assertSessionHasErrors(['name', 'permissions.0']);

        $custom = $this->role('cashier')->replicate();
        $custom->name = 'Cashier';
        $custom->slug = 'cashier-copy';
        $custom->business_id = $this->business->id;
        $this->assertNotNull($custom);
    }

    public function test_custom_role_permissions_apply_to_assigned_staff(): void
    {
        $this->actingAs($this->owner)->post('/roles', [
            'name' => 'Viewer Only',
            'permissions' => ['products.view'],
        ]);

        $viewer = $this->addStaff('viewer@example.test', 'viewer-only');

        $this->actingAs($viewer)->get('/dashboard')->assertOk();

        $context = app(TenantContext::class);
        $this->assertTrue($context->hasPermission('products.view'));
        $this->assertFalse($context->hasPermission('sales.create'));
        $this->assertTrue(Gate::forUser($viewer)->allows('products.view'));
        $this->assertFalse(Gate::forUser($viewer)->allows('sales.create'));
    }

    public function test_owner_can_edit_roles_including_system_roles_but_not_owner_role(): void
    {
        // Custom role edit.
        $this->actingAs($this->owner)->post('/roles', [
            'name' => 'Stock Clerk',
            'permissions' => ['products.view'],
        ]);
        $custom = Role::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('slug', 'stock-clerk')->firstOrFail();

        $this->actingAs($this->owner)->get('/roles/'.$custom->id.'/edit')->assertOk()->assertSee('Edit role: Stock Clerk');

        $this->actingAs($this->owner)->put('/roles/'.$custom->id, [
            'name' => 'Stock Keeper',
            'description' => 'Updated',
            'permissions' => ['products.view', 'products.edit'],
        ])->assertRedirect(route('roles.index'));

        $custom->refresh();
        $this->assertSame('Stock Keeper', $custom->name);
        $this->assertEqualsCanonicalizing(['products.view', 'products.edit'], $custom->permissions()->pluck('slug')->all());

        // System role edit: remove one permission from branch manager.
        $branchManager = $this->role('branch_manager');
        $slugs = $branchManager->permissions()->pluck('slug')->reject(fn ($slug) => $slug === 'sales.refund')->values()->all();

        $this->actingAs($this->owner)->put('/roles/'.$branchManager->id, [
            'name' => 'Branch Manager',
            'permissions' => $slugs,
        ])->assertRedirect(route('roles.index'));

        $this->assertNotContains('sales.refund', $branchManager->permissions()->pluck('slug')->all());

        // The owner role is locked.
        $ownerRole = $this->role('owner');
        $this->actingAs($this->owner)->from('/roles/'.$ownerRole->id.'/edit')->put('/roles/'.$ownerRole->id, [
            'name' => 'Boss',
            'permissions' => ['products.view'],
        ])->assertSessionHasErrors('name');
        $this->assertSame('Business Owner', $ownerRole->fresh()->name);
    }

    public function test_role_delete_rules(): void
    {
        $this->actingAs($this->owner)->post('/roles', [
            'name' => 'Temp Role',
            'permissions' => ['products.view'],
        ]);
        $role = Role::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('slug', 'temp-role')->firstOrFail();

        // Assigned role cannot be deleted.
        $this->addStaff('tempuser@example.test', 'temp-role');
        $this->actingAs($this->owner)->from('/roles')->delete('/roles/'.$role->id)
            ->assertSessionHasErrors('role');
        $this->assertDatabaseHas('roles', ['id' => $role->id]);

        // Unassign, then delete.
        \Illuminate\Support\Facades\DB::table('user_roles')
            ->where('business_id', $this->business->id)->where('role_id', $role->id)->delete();
        $this->actingAs($this->owner)->get('/roles')
            ->assertOk()
            ->assertSee('data-confirm="Delete role Temp Role? This cannot be undone."', false);
        $this->actingAs($this->owner)->delete('/roles/'.$role->id)->assertRedirect(route('roles.index'));
        $this->assertDatabaseMissing('roles', ['id' => $role->id]);

        // System roles cannot be deleted.
        $cashierRole = $this->role('cashier');
        $this->actingAs($this->owner)->from('/roles')->delete('/roles/'.$cashierRole->id)
            ->assertSessionHasErrors('role');
        $this->assertDatabaseHas('roles', ['id' => $cashierRole->id]);
    }

    public function test_role_permissions_gates(): void
    {
        $cashier = $this->addStaff('cashier@example.test', 'cashier');
        $this->actingAs($cashier)->get('/roles')->assertForbidden();
        $this->actingAs($cashier)->post('/roles', ['name' => 'X', 'permissions' => ['products.view']])->assertForbidden();

        // Branch manager can view roles but cannot create, edit or delete them.
        $manager = $this->addStaff('manager@example.test', 'branch_manager');
        $custom = new Role(['name' => 'Other Role', 'slug' => 'other-role', 'is_system' => false]);
        $custom->business_id = $this->business->id;
        $custom->save();

        $this->actingAs($manager)->get('/roles')->assertOk();
        $this->actingAs($manager)->get('/roles/create')->assertForbidden();
        $this->actingAs($manager)->post('/roles', ['name' => 'X', 'permissions' => ['products.view']])->assertForbidden();
        $this->actingAs($manager)->put('/roles/'.$custom->id, ['name' => 'Y', 'permissions' => ['products.view']])->assertForbidden();
        $this->actingAs($manager)->delete('/roles/'.$custom->id)->assertForbidden();
    }

    public function test_cross_tenant_role_actions_are_blocked(): void
    {
        [$otherOwner] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Other Roles Biz',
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

        $role = $this->role('cashier');

        $this->actingAs($otherOwner)->get('/roles/'.$role->id.'/edit')->assertNotFound();
        $this->actingAs($otherOwner)->put('/roles/'.$role->id, [
            'name' => 'Stolen', 'permissions' => ['products.view'],
        ])->assertNotFound();
        $this->actingAs($otherOwner)->delete('/roles/'.$role->id)->assertNotFound();

        $this->assertSame('Cashier', $role->fresh()->name);
        $this->assertTrue($role->fresh()->is_system);
        $this->assertGreaterThan(0, Permission::query()->count());
    }
}
