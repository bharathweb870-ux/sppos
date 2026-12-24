<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessSetting;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmailVerificationController extends Controller
{
    public function notice(Request $request): View|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return $this->postVerificationRedirect($request);
        }

        return view('auth.verify-email');
    }

    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = User::query()->findOrFail($id);

        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            abort(403);
        }

        if ($request->user()->id !== $user->id) {
            abort(403);
        }

        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->markEmailAsVerified();
            event(new Verified($request->user()));
        }

        $ownedBusiness = Business::query()
            ->where('owner_user_id', $request->user()->id)
            ->where('status', 'active')
            ->first();

        if ($ownedBusiness !== null) {
            $request->session()->put('current_business_id', $ownedBusiness->id);

            $subscription = $ownedBusiness->currentSubscription();
            $entitlements = app(\App\Services\PlanEntitlements::class);

            if ($subscription === null || ! $entitlements->isEntitled($ownedBusiness)) {
                return redirect()->route($subscription !== null && $subscription->isPending()
                    ? 'subscription.checkout'
                    : 'subscription.index');
            }

            $settings = BusinessSetting::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $ownedBusiness->id)
                ->first();

            if ($settings === null || $settings->onboarding_completed_at === null) {
                return redirect()->route('onboarding');
            }
        }

        return redirect()->intended(route('dashboard', absolute: false).'?verified=1');
    }

    public function send(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return $this->postVerificationRedirect($request);
        }

        $request->user()->sendEmailVerificationNotification();

        return back()->with('status', 'verification-link-sent');
    }

    private function postVerificationRedirect(Request $request): RedirectResponse
    {
        $user = $request->user();
        $ownedBusiness = Business::query()
            ->where('owner_user_id', $user->id)
            ->where('status', 'active')
            ->first();

        if ($ownedBusiness !== null) {
            $request->session()->put('current_business_id', $ownedBusiness->id);
            $subscription = $ownedBusiness->currentSubscription();
            $entitlements = app(\App\Services\PlanEntitlements::class);

            if ($subscription === null || ! $entitlements->isEntitled($ownedBusiness)) {
                return redirect()->route($subscription !== null && $subscription->isPending()
                    ? 'subscription.checkout'
                    : 'subscription.index');
            }

            $settings = BusinessSetting::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $ownedBusiness->id)
                ->first();

            if ($settings === null || $settings->onboarding_completed_at === null) {
                return redirect()->route('onboarding');
            }
        }

        return redirect()->route('dashboard');
    }
}
