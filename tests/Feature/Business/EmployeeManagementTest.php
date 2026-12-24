<?php

namespace Tests\Feature\Business;

use App\Models\Branch;
use App\Models\BranchUserAccess;
use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessType;
use App\Models\Employee;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserRole;
use App\Services\BusinessProvisioner;
use App\Services\EmployeeInviter;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EmployeeManagementTest extends TestCase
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
            'business_name' => 'Staff Biz',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Staff Owner',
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

    private function role(string $slug): Role
    {
        return Role::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('slug', $slug)->firstOrFail();
    }

    private function addStaff(string $email, array $roleSlugs, array $branchIds): User
    {
        $user = User::factory()->create(['email' => $email, 'email_verified_at' => now()]);

        $membership = new BusinessMembership(['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        $membership->business_id = $this->business->id;
        $membership->save();

        foreach ($roleSlugs as $slug) {
            $userRole = new UserRole(['user_id' => $user->id, 'role_id' => $this->role($slug)->id]);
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

    private function inviteEmployee(string $name, string $email, string $roleSlug = 'cashier', ?int $branchId = null): Employee
    {
        [$employee] = app(EmployeeInviter::class)->invite(
            $this->business,
            $this->owner,
            [
                'name' => $name,
                'email' => $email,
                'role_id' => $this->role($roleSlug)->id,
                'branch_id' => $branchId ?? $this->mainBranch->id,
            ]
        );

        return $employee;
    }

    public function test_owner_can_list_and_invite_employee(): void
    {
        Notification::fake();

        $this->actingAs($this->owner)->get('/employees')->assertOk()->assertSee('No employees yet');
        $this->actingAs($this->owner)->get('/employees/create')->assertOk()->assertSee('Add employee');

        $this->actingAs($this->owner)->post('/employees', [
            'employee_name' => 'New Staff',
            'employee_email' => 'newstaff@example.test',
            'employee_role' => 'cashier',
            'employee_branch_id' => $this->mainBranch->id,
        ])->assertRedirect(route('employees.index'));

        $user = User::query()->where('email', 'newstaff@example.test')->firstOrFail();
        $employee = Employee::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('EMP-0001', $employee->employee_code);
        $this->assertSame($this->mainBranch->id, (int) $employee->branch_id);

        $this->assertDatabaseHas('business_memberships', [
            'business_id' => $this->business->id, 'user_id' => $user->id, 'status' => 'active',
        ]);
        $this->assertDatabaseHas('user_roles', [
            'business_id' => $this->business->id, 'user_id' => $user->id, 'role_id' => $this->role('cashier')->id,
        ]);
        Notification::assertSentTo($user, ResetPassword::class);

        $this->actingAs($this->owner)->get('/employees')
            ->assertOk()
            ->assertSee('New Staff')
            ->assertSee('newstaff@example.test')
            ->assertSee('Cashier');

        // Same email cannot be invited twice.
        $this->actingAs($this->owner)->from('/employees/create')->post('/employees', [
            'employee_name' => 'New Staff',
            'employee_email' => 'newstaff@example.test',
            'employee_role' => 'cashier',
            'employee_branch_id' => $this->mainBranch->id,
        ])->assertSessionHasErrors('employee_email');
    }

    public function test_employee_permissions_and_branch_scoping(): void
    {
        Notification::fake();

        $this->inviteEmployee('Hidden Staff', 'hidden@example.test', 'cashier', $this->secondBranch->id);

        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->actingAs($cashier)->get('/employees')->assertForbidden();
        $this->actingAs($cashier)->post('/employees', [])->assertForbidden();

        // Branch manager only manages staff in assigned branches.
        $manager = $this->addStaff('manager@example.test', ['branch_manager'], [$this->mainBranch->id]);

        $this->actingAs($manager)->get('/employees')
            ->assertOk()
            ->assertDontSee('Hidden Staff');

        $this->actingAs($manager)->post('/employees', [
            'employee_name' => 'Wrong Branch',
            'employee_email' => 'wrongbranch@example.test',
            'employee_role' => 'cashier',
            'employee_branch_id' => $this->secondBranch->id,
        ])->assertForbidden();

        $this->actingAs($manager)->post('/employees', [
            'employee_name' => 'Main Staff',
            'employee_email' => 'mainstaff@example.test',
            'employee_role' => 'cashier',
            'employee_branch_id' => $this->mainBranch->id,
        ])->assertRedirect(route('employees.index'));

        // Branch manager can reset access but cannot deactivate staff.
        $mainStaff = Employee::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->whereHas('user', fn ($query) => $query->where('email', 'mainstaff@example.test'))
            ->firstOrFail();

        $this->actingAs($manager)->post('/employees/'.$mainStaff->id.'/reset-access')
            ->assertRedirect(route('employees.index'));
        Notification::assertSentTo($mainStaff->user, ResetPassword::class);

        $this->actingAs($manager)->post('/employees/'.$mainStaff->id.'/deactivate')->assertForbidden();
        $this->assertSame('active', $mainStaff->fresh()->status);
    }

    public function test_owner_can_edit_employee_role_and_branches(): void
    {
        $employee = $this->inviteEmployee('Edit Me', 'editme@example.test');

        $this->actingAs($this->owner)->get('/employees/'.$employee->id.'/edit')
            ->assertOk()
            ->assertSee('Edit employee: Edit Me');

        $this->actingAs($this->owner)->put('/employees/'.$employee->id, [
            'name' => 'Renamed Staff',
            'role' => 'supervisor',
            'branch_ids' => [$this->mainBranch->id, $this->secondBranch->id],
        ])->assertRedirect(route('employees.index'));

        $this->assertSame('Renamed Staff', $employee->fresh()->user->name);

        $roles = \Illuminate\Support\Facades\DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('user_roles.business_id', $this->business->id)
            ->where('user_roles.user_id', $employee->user_id)
            ->pluck('roles.slug')->all();
        $this->assertSame(['supervisor'], $roles);

        $branchIds = BranchUserAccess::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('user_id', $employee->user_id)
            ->pluck('branch_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $this->assertSame([$this->mainBranch->id, $this->secondBranch->id], $branchIds);

        // Validation.
        $this->actingAs($this->owner)->from('/employees/'.$employee->id.'/edit')->put('/employees/'.$employee->id, [
            'name' => 'Renamed Staff',
            'role' => 'owner',
            'branch_ids' => [],
        ])->assertSessionHasErrors(['role', 'branch_ids']);
    }

    public function test_owner_can_deactivate_and_activate_employee_with_confirmation_dialog(): void
    {
        Notification::fake();
        $employee = $this->inviteEmployee('Deactivate Me', 'deactivate@example.test');
        $staffUser = $employee->user;

        $this->actingAs($this->owner)->get('/employees')
            ->assertOk()
            ->assertSee('data-confirm="Deactivate Deactivate Me? They will lose access to this business immediately."', false);

        $this->actingAs($this->owner)->post('/employees/'.$employee->id.'/deactivate')
            ->assertRedirect(route('employees.index'));

        $this->assertSame('inactive', $employee->fresh()->status);
        $this->assertSame('inactive', BusinessMembership::query()
            ->where('business_id', $this->business->id)->where('user_id', $employee->user_id)->value('status'));

        // Deactivated staff cannot open the workspace.
        $this->actingAs($staffUser)->get('/dashboard')->assertRedirect(route('businesses.choose'));

        $this->actingAs($this->owner)->get('/employees')
            ->assertOk()
            ->assertSee('data-confirm="Activate Deactivate Me? They will get access to this business again."', false);

        $this->actingAs($this->owner)->post('/employees/'.$employee->id.'/activate')
            ->assertRedirect(route('employees.index'));

        $this->assertSame('active', $employee->fresh()->status);
        $this->assertSame('active', BusinessMembership::query()
            ->where('business_id', $this->business->id)->where('user_id', $employee->user_id)->value('status'));

        // The staff member is a cashier, so the Admin Dashboard sends them to the POS entry page.
        $this->actingAs($staffUser)->get('/dashboard')->assertRedirect(route('cash.index'));
    }

    public function test_reset_access_sends_link_and_is_blocked_when_inactive(): void
    {
        Notification::fake();
        $employee = $this->inviteEmployee('Reset Me', 'resetme@example.test');

        $this->actingAs($this->owner)->get('/employees')
            ->assertOk()
            ->assertSee('data-confirm="Send a password reset link to resetme@example.test?"', false);

        $this->actingAs($this->owner)->post('/employees/'.$employee->id.'/reset-access')
            ->assertRedirect(route('employees.index'));
        Notification::assertSentTo($employee->user, ResetPassword::class);

        $this->actingAs($this->owner)->post('/employees/'.$employee->id.'/deactivate');

        $this->actingAs($this->owner)->from('/employees')
            ->post('/employees/'.$employee->id.'/reset-access')
            ->assertSessionHasErrors('employee');
    }

    public function test_employee_plan_limit_is_enforced(): void
    {
        Notification::fake();

        foreach ([1, 2, 3] as $i) {
            $this->actingAs($this->owner)->post('/employees', [
                'employee_name' => 'Staff '.$i,
                'employee_email' => 'staff'.$i.'@example.test',
                'employee_role' => 'cashier',
                'employee_branch_id' => $this->mainBranch->id,
            ])->assertRedirect(route('employees.index'));
        }

        $this->actingAs($this->owner)->from('/employees/create')->post('/employees', [
            'employee_name' => 'Staff 4',
            'employee_email' => 'staff4@example.test',
            'employee_role' => 'cashier',
            'employee_branch_id' => $this->mainBranch->id,
        ])->assertSessionHasErrors('employee_name');

        $this->assertSame(3, Employee::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
        $this->assertDatabaseMissing('users', ['email' => 'staff4@example.test']);
    }

    public function test_cross_tenant_employee_actions_are_blocked(): void
    {
        Notification::fake();
        $foreignEmployee = $this->inviteEmployee('Foreign Staff', 'foreignstaff@example.test');

        [$otherOwner, $otherBusiness] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Other Staff Biz',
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

        $plan = \App\Models\SubscriptionPlan::query()->where('slug', 'trial')->firstOrFail();
        $subscription = new \App\Models\Subscription([
            'subscription_plan_id' => $plan->id,
            'status' => \App\Models\Subscription::STATUS_TRIAL,
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'trial_ends_at' => now()->addDays((int) $plan->trial_days),
        ]);
        $subscription->business_id = $otherBusiness->id;
        $subscription->save();

        $this->actingAs($otherOwner)->get('/employees/'.$foreignEmployee->id.'/edit')->assertNotFound();
        $this->actingAs($otherOwner)->put('/employees/'.$foreignEmployee->id, [
            'name' => 'Hacked', 'role' => 'cashier', 'branch_ids' => [$this->mainBranch->id],
        ])->assertNotFound();
        $this->actingAs($otherOwner)->post('/employees/'.$foreignEmployee->id.'/deactivate')->assertNotFound();
        $this->actingAs($otherOwner)->post('/employees/'.$foreignEmployee->id.'/reset-access')->assertNotFound();

        $this->assertSame('active', $foreignEmployee->fresh()->status);
        $this->assertSame('Foreign Staff', $foreignEmployee->fresh()->user->name);

        // The list of another business does not show this employee.
        $this->actingAs($otherOwner)->get('/employees')->assertOk()->assertDontSee('Foreign Staff');
        $this->assertNotNull($otherBusiness);
    }
}
