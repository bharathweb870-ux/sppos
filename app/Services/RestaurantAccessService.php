<?php

namespace App\Services;

use App\Models\BranchUserAccess;
use App\Models\BusinessMembership;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;

/**
 * Central restaurant authorization:
 * module compatibility + module enabled + subscription entitlement + permission + branch.
 */
class RestaurantAccessService
{
    public function __construct(private readonly ModuleAccessService $modules)
    {
    }

    /**
     * @param  array<int, string>  $fallbackPermissions
     */
    public function allows(TenantContext $context, string $permission, ?int $branchId = null, array $fallbackPermissions = []): bool
    {
        $business = $context->business();
        if ($business === null || ! $context->isSet()) {
            return false;
        }

        if (! $this->modules->allowsBusinessModule($business, 'restaurant')) {
            return false;
        }

        $permitted = $context->hasPermission($permission);
        foreach ($fallbackPermissions as $fallback) {
            if ($context->hasPermission($fallback)) {
                $permitted = true;
                break;
            }
        }
        if (! $permitted) {
            return false;
        }

        return $branchId === null || $context->canAccessBranch($branchId);
    }

    /**
     * @param  array<int, string>  $fallbackPermissions
     */
    public function authorize(TenantContext $context, string $permission, ?int $branchId = null, array $fallbackPermissions = []): void
    {
        abort_unless($this->allows($context, $permission, $branchId, $fallbackPermissions), 403);
    }

    public function authorizeRecord(TenantContext $context, ?int $businessId, int $branchId): void
    {
        abort_unless($businessId === $context->businessId(), 404);
        abort_unless($context->canAccessBranch($branchId), 403);
    }

    /**
     * Active staff members that can be assigned as waiter or delivery staff in a branch.
     *
     * @return Collection<int, User>
     */
    public function waiters(TenantContext $context, int $branchId): Collection
    {
        $businessId = (int) $context->businessId();

        $memberIds = BusinessMembership::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('status', 'active')
            ->pluck('user_id')
            ->all();

        if ($memberIds === []) {
            return new Collection();
        }

        $branchUserIds = BranchUserAccess::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('branch_id', $branchId)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $ownerId = (int) ($context->business()?->owner_user_id ?? 0);

        $allowed = array_values(array_unique(array_merge($branchUserIds, [$ownerId])));

        return User::query()
            ->whereIn('id', $memberIds)
            ->whereIn('id', $allowed)
            ->orderBy('name')
            ->get();
    }
}
