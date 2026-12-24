<?php

namespace App\Http\Middleware;

use App\Models\Business;
use App\Services\PlanEntitlements;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveSubscription
{
    private const ALLOWED_ROUTE_NAMES = [
        'subscription.index',
        'subscription.select',
        'subscription.store',
        'subscription.checkout',
        'subscription.checkout.store',
        'subscription.callback',
        'subscription.status',
        'subscription.status.check',
        'subscription.upgrade',
        'subscription.packages',
        'subscription.plans',
        'subscription.choose',
        'subscription.payment',
        'subscriptions.index',
        'subscriptions.select',
        'subscriptions.checkout',
        'subscriptions.callback',
        'subscriptions.status',
        'subscriptions.upgrade',
        'subscriptions.packages',
        'subscriptions.plans',
        'subscriptions.choose',
        'subscriptions.payment',
        'verification.notice',
        'verification.verify',
        'verification.send',
        'logout',
        'business.logo',
        'businesses.choose',
        'businesses.switch',
        'home',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $context = app(TenantContext::class);

        if (! $context->isSet()) {
            return $next($request);
        }

        $business = $context->business();
        if (! $business instanceof Business) {
            return $next($request);
        }

        $entitlements = app(PlanEntitlements::class);

        if ($entitlements->isEntitled($business)) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();

        if ($routeName !== null && in_array($routeName, self::ALLOWED_ROUTE_NAMES, true)) {
            return $next($request);
        }

        $subscription = $business->currentSubscription();
        $user = $request->user();

        if ($user !== null && (int) $business->owner_user_id === (int) $user->id) {
            if ($subscription !== null && $subscription->isPending()) {
                return redirect()->route('subscription.checkout');
            }

            if ($subscription !== null) {
                return redirect()->route('subscription.status');
            }

            return redirect()->route('subscription.index');
        }

        return redirect()->route('home');
    }
}
