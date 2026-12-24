<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Permission;
use App\Models\Role;

class RoleProvisioner
{
    public function __construct(private readonly PermissionCatalog $catalog)
    {
    }

    /**
     * Create the default roles for a new business, based on config/roles.php.
     */
    public function createDefaultRoles(Business $business): void
    {
        if (Permission::query()->doesntExist()) {
            $this->catalog->sync();
        }

        $permissionIds = Permission::query()->pluck('id', 'slug');

        foreach (config('roles.templates', []) as $slug => $template) {
            $role = new Role([
                'name' => $template['name'],
                'slug' => $slug,
                'description' => $template['description'] ?? null,
                'interface' => $template['interface'] ?? Role::INTERFACE_ADMIN,
                'is_system' => true,
            ]);
            $role->business_id = $business->id;
            $role->save();

            $wanted = $template['permissions'] === ['*']
                ? $permissionIds->keys()->all()
                : $template['permissions'];

            $ids = collect($wanted)
                ->map(fn (string $permissionSlug) => $permissionIds[$permissionSlug] ?? null)
                ->filter()
                ->values()
                ->all();

            $role->permissions()->sync($ids);
        }
    }
}
