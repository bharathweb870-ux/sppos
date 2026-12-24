<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformRole
{
    /**
     * Allow only the listed platform roles. Super Admin always passes.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $admin = $request->user('platform_admin');

        abort_if($admin === null, 403);

        if ($admin->isSuperAdmin() || in_array($admin->role, $roles, true)) {
            return $next($request);
        }

        abort(403, 'You do not have access to this area.');
    }
}
