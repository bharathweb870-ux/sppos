<?php

use App\Http\Middleware\EnsureAdminInterface;
use App\Http\Middleware\EnsureModule;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsurePlatformRole;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant' => IdentifyTenant::class,
            'subscription' => \App\Http\Middleware\EnsureActiveSubscription::class,
            'interface.admin' => EnsureAdminInterface::class,
            'feature' => \App\Http\Middleware\EnsureFeature::class,
            'module' => EnsureModule::class,
            'platform.admin' => EnsurePlatformAdmin::class,
            'platform.role' => EnsurePlatformRole::class,
        ]);

        $middleware->append(SecurityHeaders::class);

        // Tenant context must exist before route model binding applies the tenant scope.
        $middleware->prependToPriorityList(\Illuminate\Routing\Middleware\SubstituteBindings::class, IdentifyTenant::class);

        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('admin', 'admin/*')
            ? route('admin.login')
            : route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
