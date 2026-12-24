<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\BranchUserAccess;
use App\Models\BusinessMembership;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Services\EmployeeInviter;
use App\Services\PlanEntitlements;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    public function __construct(
        private readonly PlanEntitlements $entitlements,
        private readonly EmployeeInviter $inviter,
    ) {
    }

    public function index(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'employees.view');

        $business = $context->business();

        $employees = Employee::query()
            ->where('business_id', $business->id)
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('branch_id', $context->branchIds() ?? []))
            ->with(['user', 'branch'])
            ->orderBy('id')
            ->get();

        $userIds = $employees->pluck('user_id')->all();

        $rolesByUser = DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('user_roles.business_id', $business->id)
            ->whereIn('user_roles.user_id', $userIds)
            ->select('user_roles.user_id', 'roles.name')
            ->get()
            ->groupBy('user_id')
            ->map(fn ($rows) => $rows->pluck('name')->all());

        $branchesByUser = BranchUserAccess::query()
            ->where('business_id', $business->id)
            ->whereIn('user_id', $userIds)
            ->with('branch')
            ->get()
            ->groupBy('user_id')
            ->map(fn ($rows) => $rows->pluck('branch.name')->filter()->values()->all());

        return view('tenant.employees.index', [
            'business' => $business,
            'employees' => $employees,
            'rolesByUser' => $rolesByUser,
            'branchesByUser' => $branchesByUser,
            'entitlements' => $this->entitlements,
        ]);
    }

    public function create(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'employees.create');

        $business = $context->business();

        return view('tenant.employees.create', [
            'business' => $business,
            'roles' => $this->assignableRoles($business),
            'branches' => $this->accessibleBranches($context),
            'entitlements' => $this->entitlements,
        ]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'employees.create');

        $business = $context->business();

        $data = $request->validate([
            'employee_name' => ['required', 'string', 'max:120'],
            'employee_email' => ['required', 'string', 'email', 'max:255'],
            'employee_role' => [
                'required', 'string',
                Rule::exists('roles', 'slug')
                    ->where(fn ($query) => $query->where('business_id', $business->id)->where('slug', '!=', 'owner')),
            ],
            'employee_branch_id' => [
                'required', 'integer',
                Rule::exists('branches', 'id')->where(fn ($query) => $query->where('business_id', $business->id)),
            ],
            'employee_password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        $branchId = (int) $data['employee_branch_id'];
        abort_unless($context->canAccessBranch($branchId), 403, 'You cannot add staff to this branch.');

        if (! $this->entitlements->canAddEmployee($business)) {
            throw ValidationException::withMessages([
                'employee_name' => 'Your current plan does not allow more employees. Upgrade your plan to add more.',
            ]);
        }

        $existingUser = User::query()->where('email', $data['employee_email'])->first();
        if ($existingUser !== null) {
            $alreadyMember = BusinessMembership::query()
                ->where('business_id', $business->id)
                ->where('user_id', $existingUser->id)
                ->exists();

            if ($alreadyMember) {
                throw ValidationException::withMessages([
                    'employee_email' => 'This user is already a member of this business.',
                ]);
            }
        }

        $role = Role::query()
            ->where('business_id', $business->id)
            ->where('slug', $data['employee_role'])
            ->firstOrFail();

        [$employee, $isNewUser] = $this->inviter->invite($business, $request->user(), [
            'name' => $data['employee_name'],
            'email' => $data['employee_email'],
            'role_id' => $role->id,
            'branch_id' => $branchId,
            'password' => $data['employee_password'] ?? null,
        ]);

        $message = $isNewUser
            ? (empty($data['employee_password'])
                ? 'Employee added. A link to set the password was sent to '.$data['employee_email'].'.'
                : 'Employee added. They can sign in with the password you set.')
            : 'Employee added to this workspace.';

        return redirect()->route('employees.index')->with('status', $message);
    }

    public function edit(Request $request, TenantContext $context, Employee $employee): View
    {
        $this->authorizeEmployee($context, $employee, 'employees.edit');

        $business = $context->business();
        $employee->load(['user', 'branch']);

        $currentRoleSlug = DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('user_roles.business_id', $business->id)
            ->where('user_roles.user_id', $employee->user_id)
            ->value('roles.slug');

        $currentBranchIds = BranchUserAccess::query()
            ->where('business_id', $business->id)
            ->where('user_id', $employee->user_id)
            ->pluck('branch_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return view('tenant.employees.edit', [
            'business' => $business,
            'employee' => $employee,
            'roles' => $this->assignableRoles($business),
            'branches' => $this->accessibleBranches($context),
            'currentRoleSlug' => $currentRoleSlug,
            'currentBranchIds' => $currentBranchIds,
        ]);
    }

    public function update(Request $request, TenantContext $context, Employee $employee): RedirectResponse
    {
        $this->authorizeEmployee($context, $employee, 'employees.edit');

        $business = $context->business();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'role' => [
                'required', 'string',
                Rule::exists('roles', 'slug')
                    ->where(fn ($query) => $query->where('business_id', $business->id)->where('slug', '!=', 'owner')),
            ],
            'branch_ids' => ['required', 'array', 'min:1'],
            'branch_ids.*' => [
                'integer',
                Rule::exists('branches', 'id')->where(fn ($query) => $query->where('business_id', $business->id)),
            ],
        ]);

        $branchIds = collect($data['branch_ids'])->map(fn ($id) => (int) $id)->unique()->values()->all();
        foreach ($branchIds as $branchId) {
            abort_unless($context->canAccessBranch($branchId), 403, 'You cannot assign staff to this branch.');
        }

        $role = Role::query()
            ->where('business_id', $business->id)
            ->where('slug', $data['role'])
            ->firstOrFail();

        DB::transaction(function () use ($data, $business, $employee, $role, $branchIds) {
            $user = $employee->user;
            $user->name = $data['name'];
            $user->save();

            DB::table('user_roles')
                ->where('business_id', $business->id)
                ->where('user_id', $employee->user_id)
                ->delete();

            $userRole = new UserRole(['user_id' => $employee->user_id, 'role_id' => $role->id]);
            $userRole->business_id = $business->id;
            $userRole->save();

            DB::table('branch_user_access')
                ->where('business_id', $business->id)
                ->where('user_id', $employee->user_id)
                ->delete();

            foreach ($branchIds as $branchId) {
                $access = new BranchUserAccess(['user_id' => $employee->user_id, 'branch_id' => $branchId]);
                $access->business_id = $business->id;
                $access->save();
            }

            $employee->branch_id = $branchIds[0];
            $employee->save();
        });

        return redirect()->route('employees.index')->with('status', 'Employee "'.$data['name'].'" updated.');
    }

    public function deactivate(Request $request, TenantContext $context, Employee $employee): RedirectResponse
    {
        $this->authorizeEmployee($context, $employee, 'employees.delete');

        $business = $context->business();

        if ($employee->user_id === $business->owner_user_id) {
            throw ValidationException::withMessages([
                'employee' => 'The business owner cannot be deactivated here.',
            ]);
        }

        DB::transaction(function () use ($business, $employee) {
            $employee->status = 'inactive';
            $employee->save();

            BusinessMembership::query()
                ->where('business_id', $business->id)
                ->where('user_id', $employee->user_id)
                ->update(['status' => 'inactive']);
        });

        return redirect()->route('employees.index')
            ->with('status', $employee->user->name.' is deactivated and can no longer open this business.');
    }

    public function activate(Request $request, TenantContext $context, Employee $employee): RedirectResponse
    {
        $this->authorizeEmployee($context, $employee, 'employees.delete');

        $business = $context->business();

        DB::transaction(function () use ($business, $employee) {
            $employee->status = 'active';
            $employee->save();

            BusinessMembership::query()
                ->where('business_id', $business->id)
                ->where('user_id', $employee->user_id)
                ->update(['status' => 'active']);
        });

        return redirect()->route('employees.index')
            ->with('status', $employee->user->name.' is active again.');
    }

    public function resetAccess(Request $request, TenantContext $context, Employee $employee): RedirectResponse
    {
        $this->authorizeEmployee($context, $employee, 'employees.edit');

        if ($employee->status !== 'active') {
            throw ValidationException::withMessages([
                'employee' => 'Activate the employee before you send a password reset link.',
            ]);
        }

        Password::sendResetLink(['email' => $employee->user->email]);

        return redirect()->route('employees.index')
            ->with('status', 'Password reset link sent to '.$employee->user->email.'.');
    }

    private function authorizeAction(TenantContext $context, string $permission): void
    {
        abort_unless($context->isSet() && $context->hasPermission($permission), 403);
    }

    private function authorizeEmployee(TenantContext $context, Employee $employee, string $permission): void
    {
        $this->authorizeAction($context, $permission);

        abort_unless($employee->business_id === $context->businessId(), 404);

        if ($context->hasBranchRestriction()) {
            abort_unless(
                $employee->branch_id !== null && $context->canAccessBranch((int) $employee->branch_id),
                403
            );
        }
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Role>
     */
    private function assignableRoles(\App\Models\Business $business)
    {
        return Role::query()
            ->where('business_id', $business->id)
            ->where('slug', '!=', 'owner')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Branch>
     */
    private function accessibleBranches(TenantContext $context)
    {
        return Branch::query()
            ->where('business_id', $context->businessId())
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('id', $context->branchIds() ?? []))
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }
}
