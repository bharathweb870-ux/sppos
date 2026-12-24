<!DOCTYPE html>
<html lang="en" class="h-full bg-[#F3F6FC]">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name'))</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body { font-family: 'Inter', ui-sans-serif, system-ui, sans-serif; }

        @media (max-width: 1023.98px) {
            /* Mobile / tablet: the POS cart becomes a bottom sheet. */
            #pos-cart:not(.is-open) { display: none !important; }
            #pos-cart.is-open {
                position: fixed;
                left: 0;
                right: 0;
                bottom: 0;
                top: auto;
                z-index: 70;
                display: flex;
                max-height: 90dvh;
                width: 100%;
                overflow: hidden;
                border-radius: 1.25rem 1.25rem 0 0;
                box-shadow: 0 -12px 40px rgba(15, 23, 42, 0.28);
            }
            body.pos-cart-open { overflow: hidden; }
        }
    </style>
</head>
<body class="min-h-full font-sans text-[#172033] antialiased lg:h-full">
    @php
        $ctx = $tenantContext ?? null;
        $posNav = collect(config('navigation.pos', []))
            ->filter(function (array $item) use ($ctx) {
                if ($ctx === null) {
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
        $heldCount = $heldCount ?? 0;
        $todaySales = $todaySales ?? null;
        if ($todaySales === null && isset($branch) && $branch) {
            $todaySales = (float) \App\Models\Sale::query()
                ->where('business_id', $branch->business_id)
                ->where('branch_id', $branch->id)
                ->whereDate('sold_at', now()->toDateString())
                ->sum('total');
        }
        $todaySales = $todaySales ?? 0;
        $registerOpen = isset($registerSession) && $registerSession !== null;
        if (! isset($registerSession) && auth()->check()) {
            $businessId = isset($branch) && $branch ? $branch->business_id : (isset($business) && $business ? $business->id : null);
            if ($businessId !== null) {
                $registerOpen = \App\Models\CashRegisterSession::query()
                    ->where('business_id', $businessId)
                    ->when(isset($branch) && $branch, fn ($q) => $q->where('branch_id', $branch->id))
                    ->where('status', \App\Models\CashRegisterSession::STATUS_OPEN)
                    ->exists();
            }
        }
    @endphp

    <div class="flex min-h-full lg:h-full">
        <div id="pos-sidebar-backdrop" class="fixed inset-0 z-[55] hidden bg-slate-900/60 md:hidden"></div>
        <aside id="pos-sidebar" class="fixed inset-y-0 left-0 z-[60] hidden w-[260px] max-w-[82vw] shrink-0 flex-col bg-[#14213D] text-slate-300">
            <div class="flex h-[72px] shrink-0 items-center justify-between gap-3 border-b border-white/10 px-5">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#1769E8] text-base font-bold text-white">SP</span>
                    <div class="min-w-0">
                        <p class="truncate text-lg font-bold text-white">SPPOS</p>
                        <p class="truncate text-xs text-slate-400">Cashier POS</p>
                    </div>
                </div>
                <button type="button" id="pos-sidebar-close"
                        class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-slate-300 hover:bg-white/10 hover:text-white md:hidden"
                        aria-label="Close navigation menu">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4">
                @foreach ($posNav as $item)
                    <a href="{{ route($item['route']) }}"
                       class="flex min-h-[44px] items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs($item['active']) ? 'bg-[#1769E8] text-white' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}"
                       @if (request()->routeIs($item['active'])) aria-current="page" @endif>
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $item['icon'] ?? 'M4 6h16M4 12h16M4 18h16' }}"></path>
                        </svg>
                        <span class="truncate">{{ $item['label'] }}</span>
                    </a>
                @endforeach

                @if ($ctx && ! $ctx->isPosInterface())
                    <a href="{{ route('dashboard') }}"
                       class="mt-4 flex min-h-[44px] items-center gap-3 rounded-xl border border-white/10 px-3 py-2.5 text-sm font-medium text-slate-200 transition hover:bg-white/10 hover:text-white">
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path>
                        </svg>
                        <span class="truncate">Admin dashboard</span>
                    </a>
                @endif
            </nav>

            @if (isset($branch) && $branch && ($branches ?? collect())->count() > 1)
                <div class="shrink-0 border-t border-white/10 p-4 md:hidden">
                    <p class="mb-2 text-xs font-medium uppercase tracking-wide text-slate-400">Branch</p>
                    <form method="POST" action="{{ route('pos.branch') }}" class="flex flex-col gap-2">
                        @csrf
                        <select name="branch_id" class="w-full rounded-lg border border-white/20 bg-white/10 px-3 py-2 text-base text-white focus:border-white focus:outline-none">
                            @foreach ($branches ?? [] as $option)
                                <option value="{{ $option->id }}" @selected(isset($branch) && $option->id === $branch->id) class="text-slate-900">{{ $option->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="min-h-[44px] w-full rounded-lg bg-white/10 px-3 py-2 text-sm font-medium hover:bg-white/20">Switch branch</button>
                    </form>
                </div>
            @endif
        </aside>

        <div class="flex min-h-0 min-w-0 flex-1 flex-col">
            <header class="flex h-14 shrink-0 items-center justify-between gap-2 border-b border-[#E1E7F0] bg-[#17243D] px-3 text-white sm:h-[72px] sm:gap-4 sm:px-5">
                <div class="flex min-w-0 flex-1 items-center gap-2 sm:gap-3">
                    <button type="button" id="pos-sidebar-toggle"
                            class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-white/20 text-white hover:bg-white/10"
                            aria-label="Open navigation menu" aria-controls="pos-sidebar" aria-expanded="false">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    </button>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold">{{ $tenantBusiness->name ?? '' }}</p>
                        <p class="truncate text-xs text-slate-300">{{ $branch->name ?? '' }} · {{ $tenantBusiness->currency ?? '' }}</p>
                    </div>
                    @if (isset($branch) && $branch && ($branches ?? collect())->count() > 1)
                        <form method="POST" action="{{ route('pos.branch') }}" class="hidden items-center gap-2 lg:flex">
                            @csrf
                            <select name="branch_id" class="max-w-[160px] rounded-lg border border-white/20 bg-white/10 px-3 py-1.5 text-sm text-white focus:border-white focus:outline-none">
                                @foreach ($branches ?? [] as $option)
                                    <option value="{{ $option->id }}" @selected(isset($branch) && $option->id === $branch->id) class="text-slate-900">{{ $option->name }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="rounded-lg bg-white/10 px-3 py-1.5 text-sm font-medium hover:bg-white/20">Switch</button>
                        </form>
                    @endif
                </div>

                <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                    <div class="hidden items-center gap-2 rounded-full bg-white/10 px-3 py-1.5 text-xs font-medium lg:flex">
                        <span class="h-2 w-2 rounded-full {{ $registerOpen ? 'bg-[#16A34A]' : 'bg-[#DC2626]' }}"></span>
                        {{ $registerOpen ? 'Register open' : 'Register closed' }}
                    </div>
                    <div class="hidden text-right lg:block">
                        <p class="text-sm font-semibold">{{ auth()->user()->name }}</p>
                        <p class="text-xs text-slate-300">{{ $ctx?->isOwner() ? 'Owner' : ($ctx?->isPosInterface() ? 'Cashier' : 'Admin') }}</p>
                    </div>
                    <div class="hidden rounded-lg bg-white/10 px-3 py-1.5 text-xs lg:block">
                        Today: <span class="font-semibold">{{ number_format($todaySales, 2) }}</span>
                    </div>
                    @if ($ctx?->hasPermission('sales.hold'))
                        <a href="{{ route('pos.held') }}" class="inline-flex h-10 shrink-0 items-center rounded-lg bg-white/10 px-2.5 text-xs font-medium hover:bg-white/20 sm:px-3">
                            <span class="sm:hidden">Held&nbsp;({{ $heldCount }})</span>
                            <span class="hidden sm:inline">Held ({{ $heldCount }})</span>
                        </a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}" class="shrink-0">
                        @csrf
                        <button type="submit" class="h-10 rounded-lg bg-[#1769E8] px-2.5 text-sm font-semibold hover:bg-blue-700 sm:px-3">Log out</button>
                    </form>
                </div>
            </header>

            <main class="flex min-h-0 min-w-0 flex-1 flex-col overflow-y-auto p-3 sm:p-4">
                @if (session('status'))
                    <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                        <ul class="list-inside list-disc space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>
    @include('partials.confirm-dialog')
    <script>
        (function () {
            var sidebar = document.getElementById('pos-sidebar');
            var backdrop = document.getElementById('pos-sidebar-backdrop');
            var toggle = document.getElementById('pos-sidebar-toggle');
            var closeBtn = document.getElementById('pos-sidebar-close');
            if (!sidebar || !toggle) return;

            function openMenu() {
                sidebar.classList.remove('hidden');
                sidebar.classList.add('flex');
                if (backdrop && window.innerWidth < 768) backdrop.classList.remove('hidden');
                toggle.setAttribute('aria-expanded', 'true');
                if (window.innerWidth < 768) document.body.classList.add('overflow-hidden');
            }

            function closeMenu() {
                sidebar.classList.add('hidden');
                sidebar.classList.remove('flex');
                if (backdrop) backdrop.classList.add('hidden');
                toggle.setAttribute('aria-expanded', 'false');
                document.body.classList.remove('overflow-hidden');
            }

            toggle.addEventListener('click', openMenu);
            closeBtn?.addEventListener('click', closeMenu);
            backdrop?.addEventListener('click', closeMenu);
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && !sidebar.classList.contains('hidden')) closeMenu();
            });

            // Desktop hover-based quick navigation (click still works).
            var hoverTimer = null;
            function isDesktop() { return window.innerWidth >= 768; }
            toggle.addEventListener('mouseenter', function () { if (isDesktop()) { clearTimeout(hoverTimer); openMenu(); } });
            sidebar.addEventListener('mouseleave', function () { if (isDesktop()) { hoverTimer = setTimeout(closeMenu, 250); } });
            sidebar.addEventListener('mouseenter', function () { if (isDesktop()) { clearTimeout(hoverTimer); } });
            window.matchMedia('(min-width: 768px)').addEventListener('change', function (e) { closeMenu(); });
        })();
    </script>
    @stack('scripts')
</body>
</html>
