<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformAdmin;
use App\Notifications\PlatformAdminLoginCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminLoginController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::guard('platform_admin')->check()) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = 'admin-login:'.Str::lower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => "Too many login attempts. Try again in {$seconds} seconds.",
            ]);
        }

        $admin = PlatformAdmin::query()->where('email', $credentials['email'])->first();

        if ($admin === null || ! Hash::check($credentials['password'], $admin->password)) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        if (! $admin->is_active) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages(['email' => 'This admin account is inactive.']);
        }

        RateLimiter::clear($throttleKey);

        $code = (string) random_int(100000, 999999);
        $admin->two_factor_code_hash = Hash::make($code);
        $admin->two_factor_expires_at = now()->addMinutes(10);
        $admin->save();

        $admin->notify(new PlatformAdminLoginCode($code, 10));

        $request->session()->put('admin_mfa_id', $admin->id);
        $request->session()->put('admin_mfa_remember', $request->boolean('remember'));

        return redirect()->route('admin.mfa');
    }

    public function showMfa(Request $request): View|RedirectResponse
    {
        $admin = $this->pendingAdmin($request);

        if ($admin === null) {
            return redirect()->route('admin.login')->withErrors(['email' => 'Start again with your email and password.']);
        }

        return view('admin.auth.mfa', ['email' => $admin->email]);
    }

    public function verifyMfa(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'digits:6'],
        ]);

        $admin = $this->pendingAdmin($request);

        if ($admin === null) {
            return redirect()->route('admin.login')->withErrors(['email' => 'Start again with your email and password.']);
        }

        if (
            $admin->two_factor_code_hash === null
            || $admin->two_factor_expires_at === null
            || $admin->two_factor_expires_at->isPast()
            || ! Hash::check($data['code'], $admin->two_factor_code_hash)
        ) {
            throw ValidationException::withMessages(['code' => 'The code is invalid or expired.']);
        }

        $remember = (bool) $request->session()->pull('admin_mfa_remember', false);
        $request->session()->forget('admin_mfa_id');

        $admin->forceFill([
            'two_factor_code_hash' => null,
            'two_factor_expires_at' => null,
            'last_login_at' => now(),
        ])->save();

        Auth::guard('platform_admin')->login($admin, $remember);
        $request->session()->regenerate();

        return redirect()->route('admin.dashboard');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('platform_admin')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    private function pendingAdmin(Request $request): ?PlatformAdmin
    {
        $id = $request->session()->get('admin_mfa_id');

        if ($id === null) {
            return null;
        }

        $admin = PlatformAdmin::query()->find((int) $id);

        if ($admin === null || ! $admin->is_active) {
            return null;
        }

        if ($admin->two_factor_expires_at === null || $admin->two_factor_expires_at->isPast()) {
            return null;
        }

        return $admin;
    }
}
