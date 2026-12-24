<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('platform_admin');

        if ($admin === null || ! $admin->is_active) {
            Auth::guard('platform_admin')->logout();

            return redirect()->route('admin.login')
                ->withErrors(['email' => 'Your admin session is not active. Sign in again.']);
        }

        return $next($request);
    }
}
