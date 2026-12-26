<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\BusinessMembership;
use App\Services\InterfaceResolver;
use App\Services\PlanEntitlements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BusinessSwitchController extends Controller
{
    public function index(Request $request, PlanEntitlements $entitlements): View|RedirectResponse
    {
        $memberships = $request->user()->activeMemberships();
        $currentId = $request->session()->get('current_business_id');
        $current = $currentId !== null ? Business::query()->find($currentId) : null;

        // Free and Starter plans allow one business. Only Professional can switch.
        if ($memberships->isNotEmpty() && ! $entitlements->canSwitchBusiness($request->user(), $current)) {
            return redirect()->route('subscription.upgrade', ['feature' => 'multi_business'])
                ->with('status', 'Your plan allows one business. Upgrade to Professional to switch business.');
        }

        return view('tenant.choose-business', [
            'memberships' => $memberships,
        ]);
    }

    public function switch(Request $request, Business $business, InterfaceResolver $resolver, PlanEntitlements $entitlements): RedirectResponse
    {
        // The membership row is the only source of truth for access.
        $membership = BusinessMembership::query()
            ->where('business_id', $business->id)
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->first();

        abort_if($membership === null || $business->status !== 'active', 403);

        $currentId = $request->session()->get('current_business_id');
        $current = $currentId !== null ? Business::query()->find($currentId) : null;
        $allowed = ($current !== null && $entitlements->hasFeature($current, 'multi_business'))
            || $entitlements->hasFeature($business, 'multi_business');

        abort_unless($allowed, 403, 'Your plan allows one business. Upgrade to Professional to switch business.');

        $request->session()->put('current_business_id', $business->id);
        $request->session()->forget('pos_mode');
        // A cart is tied to one business: never carry lines across a switch.
        $request->session()->forget('pos_cart');
        $request->session()->forget('pos_branch_id');

        // Each business can give the same user a different interface.
        return redirect($resolver->entryUrl($request->user(), $business))
            ->with('status', 'Workspace switched.');
    }
}
