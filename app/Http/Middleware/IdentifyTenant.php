<?php

namespace App\Http\Middleware;

use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BranchUserAccess;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the current business from the session, verifies an active
 * membership for the authenticated user, and fills TenantContext.
 * Request input such as business_id or branch_id is never trusted here.
 */
class IdentifyTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_if(! $user instanceof User, 401);

        $context = app(TenantContext::class);
        $context->clear();

        $sessionBusinessId = $request->session()->get('current_business_id');
        $business = null;
        $membership = null;

        if ($sessionBusinessId !== null) {
            $membership = BusinessMembership::query()
                ->where('business_id', (int) $sessionBusinessId)
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->first();

            if ($membership !== null) {
                $business = Business::query()
                    ->whereKey($membership->business_id)
                    ->where('status', 'active')
                    ->first();
            }

            if ($business === null) {
                // Stale, suspended or forged session value: drop it.
                $request->session()->forget('current_business_id');
                $membership = null;
            }
        }

        if ($business === null) {
            $first = $user->activeMemberships()->first();

            if ($first !== null && $first->business !== null) {
                $business = $first->business;
                $membership = $first;
                $request->session()->put('current_business_id', $business->id);
            }
        }

        if ($business === null || $membership === null) {
            return redirect()->route('businesses.choose')
                ->with('status', 'Select an active business to continue.');
        }

        $isOwner = $business->owner_user_id === $user->id;

        if ($isOwner) {
            $permissionSlugs = Permission::query()->pluck('slug')->all();
            $branchIds = null;
        } else {
            $roleIds = DB::table('user_roles')
                ->where('business_id', $business->id)
                ->where('user_id', $user->id)
                ->pluck('role_id');

            $permissionSlugs = Role::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $business->id)
                ->whereIn('id', $roleIds)
                ->with('permissions:id,slug')
                ->get()
                ->flatMap(fn (Role $role) => $role->permissions->pluck('slug'))
                ->unique()
                ->values()
                ->all();

            // Branch restriction: non-owners only reach assigned branches.
            $branchIds = BranchUserAccess::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $business->id)
                ->where('user_id', $user->id)
                ->pluck('branch_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $interface = app(\App\Services\InterfaceResolver::class)->forUserInBusiness($user, $business);

        $context->set($business, $membership, $permissionSlugs, $branchIds, $interface);

        View::share('tenantBusiness', $business);
        View::share('tenantMembership', $membership);
        View::share('tenantContext', $context);

        return $next($request);
    }
}
