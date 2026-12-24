<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\CashRegisterSession;
use App\Models\LoginAttempt;
use App\Models\Role;
use App\Models\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = Str::transliterate(Str::lower($credentials['email']).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => "Too many login attempts. Try again in {$seconds} seconds.",
            ]);
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);

            LoginAttempt::query()->create([
                'email' => $credentials['email'],
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
                'successful' => false,
            ]);

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        $user = $request->user();

        LoginAttempt::query()->create([
            'email' => $credentials['email'],
            'user_id' => $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
            'successful' => true,
        ]);

        $membership = $user->activeMemberships()->first();
        if ($membership !== null) {
            $request->session()->put('current_business_id', $membership->business_id);
        }

        $redirect = route('dashboard', absolute: false);
        $isPosInterface = false;

        if ($membership !== null) {
            $business = Business::query()->find($membership->business_id);

            if ($business !== null) {
                $resolver = app(\App\Services\InterfaceResolver::class);
                $isPosInterface = $resolver->forUserInBusiness($user, $business) === Role::INTERFACE_POS;

                if (! $isPosInterface && (int) $business->owner_user_id === (int) $user->id) {
                    $subscription = $business->currentSubscription();
                    $entitlements = app(\App\Services\PlanEntitlements::class);

                    if ($subscription === null || ! $entitlements->isEntitled($business)) {
                        $redirect = route($subscription !== null && $subscription->isPending()
                            ? 'subscription.checkout'
                            : 'subscription.index');
                    } else {
                        $redirect = $resolver->entryUrl($user, $business);
                    }
                } else {
                    $redirect = $resolver->entryUrl($user, $business);
                }
            }
        }

        // POS users always go to the POS entry page. Ignore an old intended admin URL.
        return $isPosInterface ? redirect($redirect) : redirect()->intended($redirect);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
