<?php

namespace App\Http\Middleware;

use App\Services\ModuleAccessService;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces industry module access on the server:
 * business type compatibility + module enabled + subscription feature.
 */
class EnsureModule
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly ModuleAccessService $access,
    ) {
    }

    public function handle(Request $request, Closure $next, string $module): Response
    {
        $business = $this->context->business();

        abort_unless(
            $business !== null && $this->access->allowsBusinessModule($business, $module),
            403,
            'This module is not available for your business.'
        );

        return $next($request);
    }
}
