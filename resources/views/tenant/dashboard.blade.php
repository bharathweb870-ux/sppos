@extends('layouts.app')

@section('title', 'Dashboard - '.$business->name)

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-slate-900">Welcome, {{ auth()->user()->name }}</h1>
        <p class="mt-1 text-sm text-slate-500">Phase 2 foundation: your workspace, branches, roles and subscription are ready.</p>
    </div>

    @if (auth()->id() === $business->owner_user_id && ! $onboardingCompleted)
        <div class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-orange-200 bg-orange-50 p-5">
            <div>
                <p class="font-semibold text-slate-900">Finish your setup</p>
                <p class="mt-1 text-sm text-slate-600">Add a logo, confirm tax, add a branch, invite your team and create products.</p>
            </div>
            <a href="{{ route('onboarding') }}" class="rounded-lg bg-orange-500 px-4 py-2 text-sm font-semibold text-white hover:bg-orange-600">
                Open setup wizard
            </a>
        </div>
    @endif

    @if (($lowStockCount ?? 0) > 0)
        <div class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-amber-200 bg-amber-50 p-5">
            <div>
                <p class="font-semibold text-slate-900">Low stock alert</p>
                <p class="mt-1 text-sm text-slate-600">{{ $lowStockCount }} {{ $lowStockCount === 1 ? 'item is' : 'items are' }} at or below the low stock level in your branches.</p>
            </div>
            @if ($tenantContext->hasPermission('inventory.view'))
                <a href="{{ route('inventory.index', ['low' => 1]) }}" class="rounded-lg bg-amber-500 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-600">View low stock</a>
            @endif
        </div>
    @endif

    @if (($legacyRefundCount ?? 0) > 0 && $tenantContext->hasPermission('reports.view'))
        <div class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-rose-200 bg-rose-50 p-5">
            <div>
                <p class="font-semibold text-slate-900">Legacy refunds to review</p>
                <p class="mt-1 text-sm text-slate-600">{{ $legacyRefundCount }} refund(s) need review.</p>
            </div>
            <a href="{{ route('reports.legacy-refunds') }}" class="rounded-lg bg-rose-500 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-600">Review refunds</a>
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Business type</p>
            <p class="mt-2 text-lg font-semibold text-slate-900">{{ $business->type->name }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ $business->country }}</p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Subscription</p>
            <p class="mt-2 text-lg font-semibold text-slate-900">{{ $subscription?->plan?->name ?? 'No plan' }}</p>
            <p class="mt-1 text-sm text-slate-500">
                Status: {{ ucfirst($subscription?->status ?? 'none') }}
                @if ($subscription?->trial_ends_at)
                    &middot; trial ends {{ $subscription->trial_ends_at->format('d M Y') }}
                @endif
            </p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Branches you can access</p>
            <p class="mt-2 text-lg font-semibold text-slate-900">{{ $branches->count() }}</p>
            <p class="mt-1 text-sm text-slate-500">
                {{ $branches->pluck('name')->join(', ') ?: 'No branch assigned yet' }}
            </p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Your permissions</p>
            <p class="mt-2 text-lg font-semibold text-slate-900">{{ count($tenantContext->permissionSlugs()) }}</p>
            <p class="mt-1 text-sm text-slate-500">
                {{ $tenantContext->isOwner() ? 'Owner access' : 'Role based access' }}
            </p>
        </div>
    </div>

    <div class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-base font-semibold text-slate-900">Workspace details</h2>
        <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <dt class="text-slate-500">Business name</dt>
                <dd class="mt-1 font-medium text-slate-900">{{ $business->name }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Business email</dt>
                <dd class="mt-1 font-medium text-slate-900">{{ $business->email }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Currency / time zone</dt>
                <dd class="mt-1 font-medium text-slate-900">{{ $business->currency }} / {{ $business->timezone }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Default branch</dt>
                <dd class="mt-1 font-medium text-slate-900">{{ $branches->firstWhere('is_default', true)?->name ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Branch access</dt>
                <dd class="mt-1 font-medium text-slate-900">
                    {{ $tenantContext->hasBranchRestriction() ? 'Assigned branches only' : 'All branches' }}
                </dd>
            </div>
            <div>
                <dt class="text-slate-500">Your status</dt>
                <dd class="mt-1 font-medium text-slate-900">{{ ucfirst($tenantMembership->status) }}</dd>
            </div>
        </dl>
    </div>
@endsection
