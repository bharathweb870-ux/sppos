<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-100">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name'))</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full font-sans text-slate-800 antialiased">
    @php
        $ctx = $tenantContext ?? null;
        $unreadAlerts = $ctx !== null && auth()->check()
            ? \App\Models\AppNotification::query()
                ->where('business_id', $ctx->businessId())
                ->where('user_id', auth()->id())
                ->whereNull('read_at')
                ->count()
            : 0;
        $sectionIcons = [
            'Overview' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6',
            'Sales' => 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z',
            'Inventory' => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4',
            'Purchasing' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2',
            'Customers & Finance' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z',
            'Catalogue' => 'M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z',
            'People & Settings' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z',
            'Industry' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4',
            'Other' => 'M4 6h16M4 12h16M4 18h16',
        ];
        $navItems = collect(config('navigation.admin', []))
            ->filter(function (array $item) use ($ctx) {
                if ($ctx === null) {
                    return false;
                }
                if (! empty($item['owner_only']) && ! $ctx->isOwner()) {
                    return false;
                }
                $permissions = $item['permissions'] ?? [];
                if ($permissions !== [] && ! collect($permissions)->contains(fn (string $p) => $ctx->hasPermission($p))) {
                    return false;
                }

                $business = $ctx->business();
                $entitlements = app(\App\Services\PlanEntitlements::class);
                $modules = app(\App\Services\ModuleManager::class);

                if (! empty($item['feature']) && ! $entitlements->hasFeature($business, (string) $item['feature'])) {
                    return false;
                }

                if (! empty($item['module'])) {
                    $moduleKey = (string) $item['module'];
                    if (! in_array($moduleKey, $modules->keysForBusinessType($business->type?->slug), true)) {
                        return false;
                    }
                    if (! $modules->isEnabled((int) $business->id, $moduleKey)) {
                        return false;
                    }
                    if (! $entitlements->hasFeature($business, 'industry_modules')) {
                        return false;
                    }
                }

                return true;
            })
            ->values()
            ->all();
        $canSeeAlerts = collect($navItems)->contains(fn (array $item) => $item['route'] === 'notifications.index');
        $subscriptionEntitled = $ctx !== null && auth()->check()
            ? app(\App\Services\PlanEntitlements::class)->isEntitled($ctx->business())
            : true;
    @endphp
    <div class="flex min-h-screen">
        @if ($subscriptionEntitled)
        {{-- Desktop sidebar --}}
        <aside class="hidden w-64 shrink-0 flex-col bg-slate-900 text-slate-300 md:flex">
            <div class="flex h-16 items-center gap-2 border-b border-white/10 px-5">
                @if (($tenantBusiness ?? null) && ($logo = optional(\App\Models\BusinessSetting::query()->first())->logo_path))
                    <img src="{{ route('business.logo') }}?v={{ md5($logo) }}" alt="Logo" class="h-8 w-8 rounded-lg object-contain">
                @else
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-orange-500 text-sm font-bold text-white">SP</span>
                @endif
                <span class="font-semibold text-white">SaaS POS</span>
            </div>

            <div class="px-5 py-4">
                <p class="text-xs uppercase tracking-wide text-slate-500">Admin workspace</p>
                <p class="mt-1 truncate font-medium text-white">{{ $tenantBusiness->name ?? '' }}</p>
                <p class="text-xs text-slate-400">{{ optional($tenantBusiness->type ?? null)->name }}</p>
            </div>

            <nav class="flex-1 space-y-1 overflow-y-auto px-3 pb-4">
                @foreach (collect($navItems)->groupBy('section') as $section => $items)
                    <p class="flex items-center gap-2 px-3 pt-3 pb-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $sectionIcons[$section] ?? $sectionIcons['Other'] }}"/></svg>
                        {{ $section }}
                    </p>
                    @foreach ($items as $item)
                        <a href="{{ route($item['route']) }}"
                           class="flex items-center justify-between gap-3 rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs($item['active']) ? 'bg-white/10 text-white' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">
                            <span>{{ $item['label'] }}</span>
                            @if (($item['badge'] ?? null) === 'alerts' && $unreadAlerts > 0)
                                <span class="inline-flex min-w-[18px] items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-semibold leading-5 text-white">{{ $unreadAlerts }}</span>
                            @endif
                        </a>
                    @endforeach
                @endforeach

                <a href="{{ route('businesses.choose') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-slate-300 hover:bg-white/5 hover:text-white">
                    Switch business
                </a>
            </nav>

            <div class="border-t border-white/10 p-4 text-xs text-slate-400">
                <p class="truncate">{{ auth()->user()->name }}</p>
                <p class="truncate">{{ auth()->user()->email }}</p>
                <p class="mt-1 uppercase tracking-wide text-slate-500">{{ $ctx?->isOwner() ? 'Owner' : 'Admin' }}</p>
            </div>
        </aside>
        @endif

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="flex h-16 items-center justify-between gap-2 border-b border-slate-200 bg-white px-3 sm:gap-4 sm:px-4 md:px-8">
                <div class="flex min-w-0 flex-1 items-center gap-2">
                    @if ($subscriptionEntitled)
                        <button type="button" id="app-drawer-toggle"
                                class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 md:hidden"
                                aria-label="Open navigation menu" aria-controls="app-drawer" aria-expanded="false">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                        </button>
                    @endif
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-slate-900">{{ $tenantBusiness->name ?? '' }}</p>
                        <p class="truncate text-xs text-slate-500">{{ $tenantBusiness->currency ?? '' }} &middot; {{ $tenantBusiness->timezone ?? '' }}</p>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                    @if ($canSeeAlerts)
                        <a href="{{ route('notifications.index') }}" aria-label="Alerts"
                           class="relative inline-flex h-10 min-w-10 items-center justify-center gap-1 rounded-lg border border-slate-300 px-2 text-sm font-medium text-slate-700 hover:bg-slate-50 sm:px-3">
                            <span class="hidden sm:inline">Alerts</span>
                            <svg class="h-5 w-5 sm:hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                            @if ($unreadAlerts > 0)
                                <span class="inline-flex min-w-[18px] items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-semibold leading-5 text-white">{{ $unreadAlerts }}</span>
                            @endif
                        </a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="h-10 rounded-lg bg-slate-900 px-3 text-sm font-medium text-white hover:bg-slate-700">
                            Log out
                        </button>
                    </form>
                </div>
            </header>

            <main class="min-w-0 flex-1 p-3 sm:p-4 md:p-8">
                @if (session('status') || $errors->any())
                    <div class="fixed left-3 right-3 top-3 z-[80] flex flex-col gap-2 sm:left-auto sm:right-4 sm:top-4 sm:max-w-sm">
                        @if (session('status'))
                            <div id="status-toast"
                                 class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 shadow-lg">
                                <div class="flex items-start gap-3">
                                    <span class="flex-1">{{ session('status') }}</span>
                                    <button type="button" onclick="document.getElementById('status-toast')?.remove()"
                                            class="-mr-1 -mt-1 inline-flex h-8 w-8 shrink-0 items-center justify-center text-emerald-700 hover:text-emerald-900" aria-label="Close">&times;</button>
                                </div>
                            </div>
                            <script>
                                setTimeout(function () {
                                    document.getElementById('status-toast')?.remove();
                                }, 4000);
                            </script>
                        @endif

                        @if ($errors->any())
                            <div id="error-toast"
                                 class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 shadow-lg">
                                <div class="flex items-start gap-3">
                                    <ul class="flex-1 list-inside list-disc space-y-1">
                                        @foreach ($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                    <button type="button" onclick="document.getElementById('error-toast')?.remove()"
                                            class="-mr-1 -mt-1 inline-flex h-8 w-8 shrink-0 items-center justify-center text-red-700 hover:text-red-900" aria-label="Close">&times;</button>
                                </div>
                            </div>
                        @endif
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>

    @if ($subscriptionEntitled)
    {{-- Mobile navigation drawer --}}
    <div id="app-drawer" class="fixed inset-0 z-[70] hidden md:hidden" aria-hidden="true">
        <div class="absolute inset-0 bg-slate-900/50" data-drawer-close></div>
        <div class="relative flex h-full w-72 max-w-[85vw] flex-col bg-slate-900 text-slate-300 shadow-2xl"
             role="dialog" aria-modal="true" aria-label="Navigation menu">
            <div class="flex h-16 shrink-0 items-center justify-between gap-2 border-b border-white/10 px-4">
                <div class="flex min-w-0 items-center gap-2">
                    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-orange-500 text-sm font-bold text-white">SP</span>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-white">{{ $tenantBusiness->name ?? 'SaaS POS' }}</p>
                        <p class="truncate text-xs text-slate-400">{{ optional($tenantBusiness->type ?? null)->name }}</p>
                    </div>
                </div>
                <button type="button" data-drawer-close
                        class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-slate-300 hover:bg-white/10 hover:text-white"
                        aria-label="Close navigation menu">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4">
                @foreach (collect($navItems)->groupBy('section') as $section => $items)
                    <p class="flex items-center gap-2 px-3 pt-3 pb-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $sectionIcons[$section] ?? $sectionIcons['Other'] }}"/></svg>
                        {{ $section }}
                    </p>
                    @foreach ($items as $item)
                        <a href="{{ route($item['route']) }}"
                           class="flex min-h-[44px] items-center justify-between gap-3 rounded-lg px-3 py-2.5 text-sm font-medium {{ request()->routeIs($item['active']) ? 'bg-white/10 text-white' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}"
                           @if (request()->routeIs($item['active'])) aria-current="page" @endif>
                            <span>{{ $item['label'] }}</span>
                            @if (($item['badge'] ?? null) === 'alerts' && $unreadAlerts > 0)
                                <span class="inline-flex min-w-[18px] items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-semibold leading-5 text-white">{{ $unreadAlerts }}</span>
                            @endif
                        </a>
                    @endforeach
                @endforeach

                <a href="{{ route('businesses.choose') }}" class="flex min-h-[44px] items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-300 hover:bg-white/5 hover:text-white">
                    Switch business
                </a>
            </nav>

            <div class="shrink-0 border-t border-white/10 p-4 text-xs text-slate-400">
                <p class="truncate">{{ auth()->user()->name }}</p>
                <p class="truncate">{{ auth()->user()->email }}</p>
                <p class="mt-1 uppercase tracking-wide text-slate-500">{{ $ctx?->isOwner() ? 'Owner' : 'Admin' }}</p>
            </div>
        </div>
    </div>
    @endif

    @include('partials.confirm-dialog')

    @if ($subscriptionEntitled)
    <script>
        (function () {
            var drawer = document.getElementById('app-drawer');
            var toggle = document.getElementById('app-drawer-toggle');
            if (!drawer || !toggle) return;

            function openDrawer() {
                drawer.classList.remove('hidden');
                drawer.setAttribute('aria-hidden', 'false');
                toggle.setAttribute('aria-expanded', 'true');
                document.body.classList.add('overflow-hidden');
            }

            function closeDrawer() {
                drawer.classList.add('hidden');
                drawer.setAttribute('aria-hidden', 'true');
                toggle.setAttribute('aria-expanded', 'false');
                document.body.classList.remove('overflow-hidden');
            }

            toggle.addEventListener('click', openDrawer);
            drawer.querySelectorAll('[data-drawer-close]').forEach(function (el) {
                el.addEventListener('click', closeDrawer);
            });
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && !drawer.classList.contains('hidden')) closeDrawer();
            });
            window.matchMedia('(min-width: 768px)').addEventListener('change', function (e) {
                if (e.matches) closeDrawer();
            });
        })();
    </script>
    @endif
    @stack('scripts')
</body>
</html>
