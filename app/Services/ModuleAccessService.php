<?php

namespace App\Services;

use App\Models\Business;
use App\Tenancy\TenantContext;

/**
 * Central module access check:
 * business type compatibility + module enabled + permission + branch.
 */
class ModuleAccessService
{
    public function __construct(
        private readonly ModuleManager $modules,
    ) {}

    public function allowsBusinessModule(Business $business, string $module): bool
    {
        if (! in_array($module, $this->modules->keysForBusinessType($business->type?->slug), true)) {
            return false;
        }

        return $this->modules->isEnabled((int) $business->id, $module);
    }

    public function allows(TenantContext $context, string $module, string $action = 'view', ?int $branchId = null): bool
    {
        $business = $context->business();
        if (! $business instanceof Business) {
            return false;
        }

        if (! $context->hasPermission($module.'.'.$action)) {
            return false;
        }

        if ($branchId !== null && ! $context->canAccessBranch($branchId)) {
            return false;
        }

        return $this->allowsBusinessModule($business, $module);
    }

    public function authorize(TenantContext $context, string $module, string $action = 'view', ?int $branchId = null): void
    {
        abort_unless($this->allows($context, $module, $action, $branchId), 403);
    }
}
