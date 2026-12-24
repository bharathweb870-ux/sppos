<?php

namespace App\Http\Middleware;

use App\Services\InterfaceResolver;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks Cashier POS users from Admin Management routes.
 * The Dashboard redirects to the POS entry page. Other admin URLs return 403.
 */
class EnsureAdminInterface
{
    public function __construct(private readonly InterfaceResolver $resolver)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $context = app(TenantContext::class);

        if (! $context->isSet()) {
            abort(403);
        }

        if (! $context->isPosInterface()) {
            // Entering an Admin page leaves POS mode.
            $request->session()->forget('pos_mode');

            return $next($request);
        }

        if ($request->isMethod('GET')) {
            if ($request->routeIs('sales.index') && $context->hasPermission('sales.view')) {
                return redirect()->route('pos.sales');
            }

            if ($request->routeIs('dashboard')) {
                return redirect()->to($this->resolver->entryUrlForContext($context, (int) $request->user()?->id));
            }
        }

        abort(403);
    }
}
