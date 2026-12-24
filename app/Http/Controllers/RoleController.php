<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function index(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'roles.view');

        $business = $context->business();

        $roles = Role::query()
            ->where('business_id', $business->id)
            ->withCount('permissions')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();

        $userCounts = DB::table('user_roles')
            ->where('business_id', $business->id)
            ->select('role_id', DB::raw('COUNT(*) as total'))
            ->groupBy('role_id')
            ->pluck('total', 'role_id');

        return view('tenant.roles.index', [
            'business' => $business,
            'roles' => $roles,
            'userCounts' => $userCounts,
        ]);
    }

    public function create(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'roles.create');

        return view('tenant.roles.form', [
            'business' => $context->business(),
            'role' => new Role(['is_system' => false]),
            'selected' => [],
            'modules' => config('permissions.modules', []),
        ]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'roles.create');

        $business = $context->business();

        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('roles', 'name')->where(fn ($query) => $query->where('business_id', $business->id)),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'interface' => ['nullable', 'string', Rule::in([Role::INTERFACE_ADMIN, Role::INTERFACE_POS])],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['string', Rule::exists('permissions', 'slug')],
        ]);

        $base = Str::slug($data['name']) ?: 'role';
        $slug = $base;
        $counter = 2;
        while (Role::query()->where('business_id', $business->id)->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        $role = new Role([
            'name' => $data['name'],
            'slug' => $slug,
            'description' => $data['description'] ?? null,
            'interface' => $data['interface'] ?? Role::INTERFACE_ADMIN,
            'is_system' => false,
        ]);
        $role->business_id = $business->id;
        $role->save();

        $role->permissions()->sync($this->permissionIds($data['permissions']));

        return redirect()->route('roles.index')->with('status', 'Role "'.$role->name.'" created.');
    }

    public function edit(Request $request, TenantContext $context, Role $role): View
    {
        $this->authorizeAction($context, 'roles.edit');
        abort_unless($role->business_id === $context->businessId(), 404);

        return view('tenant.roles.form', [
            'business' => $context->business(),
            'role' => $role,
            'selected' => $role->permissions()->pluck('slug')->all(),
            'modules' => config('permissions.modules', []),
        ]);
    }

    public function update(Request $request, TenantContext $context, Role $role): RedirectResponse
    {
        $this->authorizeAction($context, 'roles.edit');
        abort_unless($role->business_id === $context->businessId(), 404);

        if ($role->slug === 'owner') {
            throw ValidationException::withMessages([
                'name' => 'The owner role always has every permission and cannot be changed.',
            ]);
        }

        $business = $context->business();

        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('roles', 'name')
                    ->where(fn ($query) => $query->where('business_id', $business->id))
                    ->ignore($role->id),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'interface' => ['nullable', 'string', Rule::in([Role::INTERFACE_ADMIN, Role::INTERFACE_POS])],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['string', Rule::exists('permissions', 'slug')],
        ]);

        $role->name = $data['name'];
        $role->description = $data['description'] ?? null;
        $role->interface = $data['interface'] ?? $role->interface ?? Role::INTERFACE_ADMIN;
        $role->save();

        $role->permissions()->sync($this->permissionIds($data['permissions']));

        return redirect()->route('roles.index')->with('status', 'Role "'.$role->name.'" updated.');
    }

    public function destroy(Request $request, TenantContext $context, Role $role): RedirectResponse
    {
        $this->authorizeAction($context, 'roles.delete');
        abort_unless($role->business_id === $context->businessId(), 404);

        if ($role->is_system) {
            throw ValidationException::withMessages([
                'role' => 'System roles cannot be deleted.',
            ]);
        }

        $inUse = DB::table('user_roles')
            ->where('business_id', $context->businessId())
            ->where('role_id', $role->id)
            ->exists();

        if ($inUse) {
            throw ValidationException::withMessages([
                'role' => 'This role is assigned to staff. Assign another role to them before you delete it.',
            ]);
        }

        $name = $role->name;
        $role->permissions()->detach();
        $role->delete();

        return redirect()->route('roles.index')->with('status', 'Role "'.$name.'" deleted.');
    }

    /**
     * @param  array<int, string>  $slugs
     * @return array<int, int>
     */
    private function permissionIds(array $slugs): array
    {
        return Permission::query()->whereIn('slug', $slugs)->pluck('id')->all();
    }

    private function authorizeAction(TenantContext $context, string $permission): void
    {
        abort_unless($context->isSet() && $context->hasPermission($permission), 403);
    }
}
