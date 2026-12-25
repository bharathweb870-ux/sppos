<!DOCTYPE html>
<html lang="en" class="h-full bg-kd-surface">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name'))</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body { font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif; }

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
<body class="min-h-full font-kd text-kd-on-surface antialiased lg:h-full">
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
        <div id="pos-sidebar-backdrop" class="fixed inset-0 z-[55] hidden bg-kd-on-surface/50 md:hidden"></div>
        <aside id="pos-sidebar" class="fixed inset-y-0 left-0 z-[60] hidden w-[240px] max-w-[82vw] shrink-0 flex-col border-r border-kd-outline/30 bg-kd-surface-low text-kd-secondary-text">
            <div class="flex h-[72px] shrink-0 items-center justify-between gap-3 border-b border-kd-outline/30 px-4">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="material-symbols-outlined inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-kd-primary-soft text-[22px] text-white">storefront</span>
                    <div class="min-w-0">
                        <p class="truncate text-lg font-extrabold leading-tight text-kd-on-surface">SPPOS</p>
                        <p class="truncate text-[11px] font-semibold uppercase tracking-wider text-kd-secondary-text">Cashier POS</p>
                    </div>
                </div>
                <button type="button" id="pos-sidebar-close"
                        class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-kd-secondary-text hover:bg-white md:hidden"
                        aria-label="Close navigation menu">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>

            <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4 kd-scrollbar-hide">
                @foreach ($posNav as $item)
                    <a href="{{ route($item['route']) }}"
                       class="flex min-h-[48px] items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs($item['active']) ? 'bg-white text-kd-primary shadow-sm ring-1 ring-kd-primary/15' : 'text-kd-secondary-text hover:bg-white/70 hover:text-kd-on-surface' }}"
                       @if (request()->routeIs($item['active'])) aria-current="page" @endif>
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $item['icon'] ?? 'M4 6h16M4 12h16M4 18h16' }}"></path>
                        </svg>
                        <span class="truncate">{{ $item['label'] }}</span>
                    </a>
                @endforeach

                @if ($ctx && ! $ctx->isPosInterface())
                    <a href="{{ route('dashboard') }}"
                       class="mt-4 flex min-h-[48px] items-center gap-3 rounded-xl border border-kd-outline/40 bg-white/60 px-3 py-2.5 text-sm font-semibold text-kd-on-surface transition hover:bg-white">
                        <span class="material-symbols-outlined text-[20px]">dashboard</span>
                        <span class="truncate">Admin dashboard</span>
                    </a>
                @endif
            </nav>

            @if (isset($branch) && $branch && ($branches ?? collect())->count() > 1)
                <div class="shrink-0 border-t border-kd-outline/30 p-4 md:hidden">
                    <p class="mb-2 text-[10px] font-bold uppercase tracking-widest text-kd-secondary-text">Branch</p>
                    <form method="POST" action="{{ route('pos.branch') }}" class="flex flex-col gap-2">
                        @csrf
                        <select name="branch_id" class="w-full rounded-lg border border-kd-outline/40 bg-white px-3 py-2 text-base text-kd-on-surface focus:border-kd-primary-soft focus:outline-none">
                            @foreach ($branches ?? [] as $option)
                                <option value="{{ $option->id }}" @selected(isset($branch) && $option->id === $branch->id)>{{ $option->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="min-h-[44px] w-full rounded-lg bg-kd-primary px-3 py-2 text-sm font-bold text-white hover:opacity-90">Switch branch</button>
                    </form>
                </div>
            @endif
        </aside>

        <div class="flex min-h-0 min-w-0 flex-1 flex-col">
            <header class="flex h-14 shrink-0 items-center justify-between gap-2 border-b border-kd-outline/25 bg-white px-3 text-kd-on-surface shadow-sm sm:h-[64px] sm:gap-4 sm:px-5">
                <div class="flex min-w-0 flex-1 items-center gap-2 sm:gap-3">
                    <button type="button" id="pos-sidebar-toggle"
                            class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-kd-on-surface hover:bg-kd-surface-container"
                            aria-label="Open navigation menu" aria-controls="pos-sidebar" aria-expanded="false">
                        <span class="material-symbols-outlined">menu</span>
                    </button>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-extrabold text-kd-primary sm:text-base">{{ $tenantBusiness->name ?? '' }}</p>
                        <p class="truncate text-[11px] font-semibold text-kd-secondary-text">{{ $branch->name ?? '' }} &middot; {{ $tenantBusiness->currency ?? '' }}</p>
                    </div>
                    @if (isset($branch) && $branch && ($branches ?? collect())->count() > 1)
                        <form method="POST" action="{{ route('pos.branch') }}" class="hidden items-center gap-2 lg:flex">
                            @csrf
                            <select name="branch_id" class="max-w-[160px] rounded-full border border-kd-outline/40 bg-kd-surface-low px-3 py-1.5 text-sm text-kd-on-surface focus:border-kd-primary-soft focus:outline-none">
                                @foreach ($branches ?? [] as $option)
                                    <option value="{{ $option->id }}" @selected(isset($branch) && $option->id === $branch->id)>{{ $option->name }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="rounded-full bg-kd-surface-container px-3 py-1.5 text-sm font-semibold text-kd-on-surface hover:bg-kd-surface-high">Switch</button>
                        </form>
                    @endif
                </div>

                <div class="flex shrink-0 items-center gap-1.5 sm:gap-2.5">
                    <div class="hidden items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-bold lg:flex {{ $registerOpen ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' }}">
                        <span class="h-2 w-2 rounded-full {{ $registerOpen ? 'bg-emerald-500' : 'bg-red-500' }}"></span>
                        {{ $registerOpen ? 'Register open' : 'Register closed' }}
                    </div>
                    <div class="hidden text-right lg:block">
                        <p class="text-sm font-bold leading-tight">{{ auth()->user()->name }}</p>
                        <p class="text-[11px] font-semibold text-kd-secondary-text">{{ $ctx?->isOwner() ? 'Owner' : ($ctx?->isPosInterface() ? 'Cashier' : 'Admin') }}</p>
                    </div>
                    <div class="hidden rounded-full bg-kd-surface-low px-3 py-1.5 text-xs font-semibold text-kd-secondary-text xl:block">
                        Today: <span class="font-bold text-kd-on-surface">{{ number_format($todaySales, 2) }}</span>
                    </div>
                    @if ($ctx?->hasPermission('sales.hold'))
                        <a href="{{ route('pos.held') }}" class="inline-flex h-10 shrink-0 items-center gap-1 rounded-full border border-kd-outline/40 bg-white px-2.5 text-xs font-bold text-kd-on-surface hover:bg-kd-surface-low sm:px-3">
                            <span class="material-symbols-outlined text-[18px] text-kd-primary">pause_circle</span>
                            <span>Held ({{ $heldCount }})</span>
                        </a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}" class="shrink-0">
                        @csrf
                        <button type="submit" class="inline-flex h-10 items-center gap-1 rounded-full bg-kd-primary px-3 text-xs font-bold text-white hover:opacity-90 sm:px-4 sm:text-sm">
                            <span class="material-symbols-outlined text-[18px]">logout</span>
                            <span class="hidden sm:inline">Log out</span>
                        </button>
                    </form>
                </div>
            </header>

            <main class="flex min-h-0 min-w-0 flex-1 flex-col overflow-y-auto bg-kd-surface p-3 pb-[calc(4.5rem+env(safe-area-inset-bottom))] sm:p-4 sm:pb-[calc(4.5rem+env(safe-area-inset-bottom))] lg:pb-4">
                @if (session('status'))
                    <div class="mb-3 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">
                        <span class="material-symbols-outlined text-[18px]">check_circle</span>
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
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
            window.matchMedia('(min-width: 768px)').addEventListener('change', function () { closeMenu(); });
        })();
    </script>
    @stack('scripts')
</body>
</html>
