<?php

namespace App\Tenancy;

use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\Role;

/**
 * Holds the tenant identity for the current request.
 * It is filled only by server-side checks (IdentifyTenant middleware),
 * never from request input.
 */
class TenantContext
{
    protected ?Business $business = null;

    protected ?BusinessMembership $membership = null;

    /** @var array<string, true> */
    protected array $permissions = [];

    /** @var array<int, int>|null null means every branch is allowed */
    protected ?array $branchIds = null;

    protected string $interface = Role::INTERFACE_ADMIN;

    /**
     * @param  array<int, string>  $permissionSlugs
     * @param  array<int, int>|null  $branchIds
     */
    public function set(Business $business, BusinessMembership $membership, array $permissionSlugs, ?array $branchIds, string $interface = Role::INTERFACE_ADMIN): void
    {
        $this->business = $business;
        $this->membership = $membership;
        $this->permissions = array_fill_keys($permissionSlugs, true);
        $this->branchIds = $branchIds;
        $this->interface = in_array($interface, [Role::INTERFACE_ADMIN, Role::INTERFACE_POS], true)
            ? $interface
            : Role::INTERFACE_ADMIN;
    }

    public function clear(): void
    {
        $this->business = null;
        $this->membership = null;
        $this->permissions = [];
        $this->branchIds = null;
        $this->interface = Role::INTERFACE_ADMIN;
    }

    public function isSet(): bool
    {
        return $this->business !== null;
    }

    public function business(): ?Business
    {
        return $this->business;
    }

    public function businessId(): ?int
    {
        return $this->business?->id;
    }

    public function membership(): ?BusinessMembership
    {
        return $this->membership;
    }

    public function isOwner(): bool
    {
        return $this->business !== null
            && $this->membership !== null
            && $this->business->owner_user_id === $this->membership->user_id;
    }

    public function interface(): string
    {
        return $this->interface;
    }

    public function isPosInterface(): bool
    {
        return $this->interface === Role::INTERFACE_POS;
    }

    public function isAdminInterface(): bool
    {
        return $this->interface === Role::INTERFACE_ADMIN;
    }

    public function hasPermission(string $permission): bool
    {
        return isset($this->permissions[$permission]);
    }

    /**
     * @return array<int, string>
     */
    public function permissionSlugs(): array
    {
        return array_keys($this->permissions);
    }

    public function hasBranchRestriction(): bool
    {
        return $this->branchIds !== null;
    }

    /**
     * @return array<int, int>|null null means every branch is allowed
     */
    public function branchIds(): ?array
    {
        return $this->branchIds;
    }

    public function canAccessBranch(int $branchId): bool
    {
        if ($this->business === null) {
            return false;
        }

        if ($this->branchIds === null) {
            return true;
        }

        return in_array($branchId, $this->branchIds, true);
    }
}
