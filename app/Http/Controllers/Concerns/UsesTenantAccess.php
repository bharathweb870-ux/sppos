<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Branch;
use App\Tenancy\TenantContext;

trait UsesTenantAccess
{
    protected function authorizeAction(TenantContext $context, string $permission): void
    {
        abort_unless($context->isSet() && $context->hasPermission($permission), 403);
    }

    protected function authorizeRecord(TenantContext $context, ?int $recordBusinessId): void
    {
        abort_unless($recordBusinessId === $context->businessId(), 404);
    }

    protected function authorizeBranch(TenantContext $context, int $branchId): void
    {
        abort_unless($context->canAccessBranch($branchId), 403);
    }

    protected function findBranch(TenantContext $context, int $branchId): Branch
    {
        $branch = Branch::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $context->businessId())
            ->whereKey($branchId)
            ->first();

        abort_if($branch === null, 404, 'Select a valid branch.');

        return $branch;
    }
}
