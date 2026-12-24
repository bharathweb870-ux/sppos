<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;

class PermissionCatalog
{
    /**
     * Create or update every permission defined in config/permissions.php.
     */
    public function sync(): int
    {
        $count = 0;

        foreach (config('permissions.modules', []) as $moduleKey => $module) {
            foreach ($module['permissions'] as $action => $label) {
                Permission::query()->updateOrCreate(
                    ['slug' => $moduleKey.'.'.$action],
                    [
                        'name' => $label,
                        'module' => $moduleKey,
                        'description' => $module['label'].' - '.$label,
                    ]
                );

                $count++;
            }
        }

        // Existing owner roles keep full access when new permissions are added.
        $allIds = Permission::query()->pluck('id')->all();
        Role::query()
            ->withoutGlobalScope('business')
            ->where('slug', 'owner')
            ->get()
            ->each(function (Role $role) use ($allIds) {
                $role->permissions()->syncWithoutDetaching($allIds);
            });

        return $count;
    }
}
