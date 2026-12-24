<?php

namespace App\Services;

use App\Models\Business;
use App\Models\CashRegisterSession;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Tenancy\TenantContext;

/**
 * Decides whether a user works in the Admin Management interface or the
 * Cashier POS interface for a given business. The decision uses the role
 * configuration (roles.interface), not the number of permissions.
 *
 * Permission resolution and interface resolution are separate concerns.
 */
class InterfaceResolver
{
    public function forUserInBusiness(User $user, Business $business): string
    {
        // A business owner always works in the Admin interface, even when
        // a POS role has also been assigned to them.
        if ((int) $business->owner_user_id === (int) $user->id) {
            return Role::INTERFACE_ADMIN;
        }

        $roleIds = UserRole::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->where('user_id', $user->id)
            ->pluck('role_id');

        if ($roleIds->isEmpty()) {
            return Role::INTERFACE_ADMIN;
        }

        $interfaces = Role::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->whereIn('id', $roleIds)
            ->pluck('interface');

        if ($interfaces->isEmpty()) {
            return Role::INTERFACE_ADMIN;
        }

        // Conflicting assignments are handled safely: any admin role keeps
        // the user in the Admin interface; only all-POS users become POS.
        return $interfaces->every(fn ($interface) => $interface === Role::INTERFACE_POS)
            ? Role::INTERFACE_POS
            : Role::INTERFACE_ADMIN;
    }

    /**
     * @return array<int, string>
     */
    public function permissionsFor(User $user, Business $business): array
    {
        if ((int) $business->owner_user_id === (int) $user->id) {
            return Permission::query()->pluck('slug')->all();
        }

        $roleIds = UserRole::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->where('user_id', $user->id)
            ->pluck('role_id');

        return Role::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->whereIn('id', $roleIds)
            ->with('permissions:id,slug')
            ->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('slug'))
            ->unique()
            ->values()
            ->all();
    }

    public function entryUrl(User $user, Business $business): string
    {
        if ($this->forUserInBusiness($user, $business) === Role::INTERFACE_ADMIN) {
            return route('dashboard');
        }

        return $this->posEntryUrl((int) $business->id, (int) $user->id, $this->permissionsFor($user, $business));
    }

    public function entryUrlForContext(TenantContext $context, ?int $userId = null): string
    {
        $business = $context->business();

        if ($business === null) {
            return route('businesses.choose');
        }

        if (! $context->isPosInterface()) {
            return route('dashboard');
        }

        return $this->posEntryUrl((int) $business->id, (int) ($userId ?? 0), $context->permissionSlugs());
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function posEntryUrl(int $businessId, int $userId, array $permissions): string
    {
        if (in_array('sales.create', $permissions, true)) {
            $hasOpenRegister = CashRegisterSession::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('user_id', $userId)
                ->where('status', CashRegisterSession::STATUS_OPEN)
                ->exists();

            return $hasOpenRegister ? route('pos.index') : route('cash.index');
        }

        if (in_array('restaurant.kitchen.view', $permissions, true) && ! in_array('sales.create', $permissions, true)) {
            return route('restaurant.kitchen');
        }

        if (in_array('restaurant.orders.view', $permissions, true) && ! in_array('sales.create', $permissions, true)) {
            return route('restaurant.waiter');
        }

        if (in_array('sales.view', $permissions, true)) {
            return route('pos.sales');
        }

        if (in_array('customers.view', $permissions, true)) {
            return route('customers.index');
        }

        return route('cash.index');
    }
}