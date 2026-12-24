<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\BusinessMembership;
use App\Services\InterfaceResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BusinessSwitchController extends Controller
{
    public function index(Request $request): View
    {
        return view('tenant.choose-business', [
            'memberships' => $request->user()->activeMemberships(),
        ]);
    }

    public function switch(Request $request, Business $business, InterfaceResolver $resolver): RedirectResponse
    {
        // The membership row is the only source of truth for access.
        $membership = BusinessMembership::query()
            ->where('business_id', $business->id)
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->first();

        abort_if($membership === null || $business->status !== 'active', 403);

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
