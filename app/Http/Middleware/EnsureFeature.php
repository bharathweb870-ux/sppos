<?php

namespace App\Http\Middleware;

use App\Services\PlanEntitlements;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFeature
{
    public function handle(Request $request, Closure $next, string ...$features): Response
    {
        $context = app(TenantContext::class);

        if (! $context->isSet()) {
            return $next($request);
        }

        $business = $context->business();
        if (! $business instanceof \App\Models\Business) {
            return $next($request);
        }

        $entitlements = app(PlanEntitlements::class);

        if (! $entitlements->isEntitled($business)) {
            return redirect()->route('subscription.index');
        }

        foreach ($features as $feature) {
            if (! $entitlements->hasFeature($business, $feature)) {
                return redirect()->route('subscription.upgrade', ['feature' => $feature]);
            }
        }

        return $next($request);
    }
}
