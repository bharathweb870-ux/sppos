<?php

namespace Tests\Feature\Business;

use App\Models\Branch;
use App\Models\BranchUserAccess;
use App\Models\Employee;
use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessType;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserRole;
use App\Services\BusinessProvisioner;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BranchManagementTest extends TestCase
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
            'business_name' => 'Branch Biz',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Branch Owner',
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

    private function addBranch(string $name, string $code): Branch
    {
        $branch = new Branch(['name' => $name, 'code' => $code, 'is_default' => false, 'is_active' => true]);
        $branch->business_id = $this->business->id;
        $branch->save();

        return $branch;
    }

    private function addStaff(string $email, array $roleSlugs, array $branchIds): User
    {
        $user = User::factory()->create(['email' => $email, 'email_verified_at' => now()]);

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

        foreach ($branchIds as $branchId) {
            $access = new BranchUserAccess(['user_id' => $user->id, 'branch_id' => $branchId]);
            $access->business_id = $this->business->id;
            $access->save();
        }

        return $user->fresh();
    }

    public function test_owner_can_list_add_and_edit_branches(): void
    {
        SubscriptionPlan::query()->where('slug', 'trial')->firstOrFail()->update(['max_branches' => 5]);

        $this->actingAs($this->owner)->get('/branches')
            ->assertOk()
            ->assertSee('Main Branch')
            ->assertSee('Add a branch');

        $this->actingAs($this->owner)->post('/branches', [
            'name' => 'Downtown',
            'code' => 'dt',
            'address' => '5 Down Road',
            'phone' => '+1000111',
            'business_id' => 999999,
        ])->assertRedirect(route('branches.index'));

        $downtown = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('code', 'DT')->firstOrFail();
        $this->assertSame('Downtown', $downtown->name);
        $this->assertSame($this->business->id, $downtown->business_id);
        $this->assertFalse($downtown->is_default);

        // Duplicate code inside the same business.
        $this->actingAs($this->owner)->from('/branches')->post('/branches', [
            'name' => 'Copy',
            'code' => 'DT',
        ])->assertSessionHasErrors('code');

        $this->actingAs($this->owner)->get('/branches/'.$downtown->id.'/edit')
            ->assertOk()
            ->assertSee('Edit branch: Downtown');

        $this->actingAs($this->owner)->put('/branches/'.$downtown->id, [
            'name' => 'Downtown Two',
            'code' => 'DT2',
            'address' => '6 Down Road',
            'phone' => '+1000222',
        ])->assertRedirect(route('branches.index'));

        $downtown->refresh();
        $this->assertSame('Downtown Two', $downtown->name);
        $this->assertSame('DT2', $downtown->code);
        $this->assertFalse($downtown->is_active);
    }

    public function test_plan_limit_blocks_new_branches(): void
    {
        $this->addBranch('Second', 'BR2');

        $this->actingAs($this->owner)->from('/branches')->post('/branches', [
            'name' => 'Third',
            'code' => 'BR3',
        ])->assertSessionHasErrors('name');

        $this->assertSame(2, Branch::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
    }

    public function test_default_branch_cannot_be_paused_or_deleted(): void
    {
        $this->actingAs($this->owner)->put('/branches/'.$this->mainBranch->id, [
            'name' => 'Main Branch',
            'code' => 'MAIN',
        ])->assertRedirect(route('branches.index'));

        $this->assertTrue($this->mainBranch->fresh()->is_active);

        $this->actingAs($this->owner)->from('/branches')->delete('/branches/'.$this->mainBranch->id)
            ->assertSessionHasErrors('branch');

        $this->assertDatabaseHas('branches', ['id' => $this->mainBranch->id]);
    }

    public function test_branch_delete_rules_and_access_cleanup(): void
    {
        SubscriptionPlan::query()->where('slug', 'trial')->firstOrFail()->update(['max_branches' => 5]);

        $temp = $this->addBranch('Temp', 'TMP');
        $this->actingAs($this->owner)->delete('/branches/'.$temp->id)
            ->assertRedirect(route('branches.index'));
        $this->assertDatabaseMissing('branches', ['id' => $temp->id]);

        // Branch with staff cannot be deleted.
        $staffed = $this->addBranch('Staffed', 'STF');
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$staffed->id]);
        $employee = new Employee([
            'user_id' => $cashier->id, 'branch_id' => $staffed->id, 'employee_code' => 'EMP-0001', 'status' => 'active',
        ]);
        $employee->business_id = $this->business->id;
        $employee->save();
        $this->actingAs($this->owner)->from('/branches')->delete('/branches/'.$staffed->id)
            ->assertSessionHasErrors('branch');
        $this->assertDatabaseHas('branches', ['id' => $staffed->id]);

        // Branch access rows are removed when the branch is deleted.
        $spare = $this->addBranch('Spare', 'SPR');
        $access = new BranchUserAccess(['user_id' => $cashier->id, 'branch_id' => $spare->id]);
        $access->business_id = $this->business->id;
        $access->save();

        $this->actingAs($this->owner)->delete('/branches/'.$spare->id)->assertRedirect(route('branches.index'));
        $this->assertDatabaseMissing('branch_user_access', ['branch_id' => $spare->id]);
    }

    public function test_branch_permissions_and_branch_scoping(): void
    {
        $second = $this->addBranch('Second Branch', 'BR2');

        $cashier = $this->addStaff('cashier2@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->actingAs($cashier)->get('/branches')->assertForbidden();
        $this->actingAs($cashier)->post('/branches', ['name' => 'X', 'code' => 'X'])->assertForbidden();

        // Branch manager views and edits only assigned branches, and cannot add branches.
        $manager = $this->addStaff('manager@example.test', ['branch_manager'], [$this->mainBranch->id]);

        $this->actingAs($manager)->get('/branches')
            ->assertOk()
            ->assertSee('Main Branch')
            ->assertDontSee('Second Branch');

        $this->actingAs($manager)->get('/branches/'.$second->id.'/edit')->assertForbidden();
        $this->actingAs($manager)->put('/branches/'.$second->id, ['name' => 'Hack', 'code' => 'HACK'])->assertForbidden();

        $this->actingAs($manager)->get('/branches/'.$this->mainBranch->id.'/edit')->assertOk();
        $this->actingAs($manager)->put('/branches/'.$this->mainBranch->id, [
            'name' => 'Main Branch HQ',
            'code' => 'MAIN',
            'is_active' => '1',
        ])->assertRedirect(route('branches.index'));
        $this->assertSame('Main Branch HQ', $this->mainBranch->fresh()->name);

        $this->actingAs($manager)->post('/branches', ['name' => 'New', 'code' => 'NEW'])->assertForbidden();
        $this->actingAs($manager)->delete('/branches/'.$second->id)->assertForbidden();
    }

    public function test_cross_tenant_branch_access_is_blocked(): void
    {
        SubscriptionPlan::query()->where('slug', 'trial')->firstOrFail()->update(['max_branches' => 5]);
        $foreign = $this->addBranch('Foreign Branch', 'FOR');

        [$otherOwner] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Other Biz',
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

        $this->actingAs($otherOwner)->get('/branches/'.$foreign->id.'/edit')->assertNotFound();
        $this->actingAs($otherOwner)->put('/branches/'.$foreign->id, ['name' => 'Stolen', 'code' => 'STL'])->assertNotFound();
        $this->actingAs($otherOwner)->delete('/branches/'.$foreign->id)->assertNotFound();

        $this->assertSame('Foreign Branch', $foreign->fresh()->name);
    }
}
