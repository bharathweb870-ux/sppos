@php
    $admin = auth('platform_admin')->user();
    $adminLinks = array_values(array_filter([
        ['route' => 'admin.dashboard', 'label' => 'Dashboard', 'active' => 'admin.dashboard', 'show' => true],
        ['route' => 'admin.businesses.index', 'label' => 'Businesses', 'active' => 'admin.businesses.*', 'show' => true],
        ['route' => 'admin.business-categories.index', 'label' => 'Business categories', 'active' => 'admin.business-categories.*', 'show' => optional($admin)->isSuperAdmin()],
        ['route' => 'admin.business-types.index', 'label' => 'Business types', 'active' => 'admin.business-types.*', 'show' => optional($admin)->isSuperAdmin()],
        ['route' => 'admin.pos-templates.index', 'label' => 'POS templates', 'active' => 'admin.pos-templates.*', 'show' => optional($admin)->isSuperAdmin()],
        ['route' => 'admin.plans.index', 'label' => 'Subscription plans', 'active' => 'admin.plans.*', 'show' => optional($admin)->isSuperAdmin()],
        ['route' => 'admin.shared-attributes.index', 'label' => 'Shared attributes', 'active' => 'admin.shared-attributes.*', 'show' => optional($admin)->isSuperAdmin()],
        ['route' => 'admin.global-units.index', 'label' => 'Global units', 'active' => 'admin.global-units.*', 'show' => optional($admin)->isSuperAdmin()],
        ['route' => 'admin.industry-config.index', 'label' => 'Industry configuration', 'active' => 'admin.industry-config.*', 'show' => optional($admin)->isSuperAdmin()],
        ['route' => 'admin.subscriptions.index', 'label' => 'Subscriptions', 'active' => 'admin.subscriptions.*', 'show' => optional($admin)->canViewFinancials()],
        ['route' => 'admin.payments.index', 'label' => 'Payments', 'active' => 'admin.payments.*', 'show' => optional($admin)->canViewFinancials()],
        ['route' => 'admin.admins.index', 'label' => 'Platform admins', 'active' => 'admin.admins.*', 'show' => optional($admin)->isSuperAdmin()],
        ['route' => 'admin.settings.edit', 'label' => 'Platform settings', 'active' => 'admin.settings.*', 'show' => optional($admin)->isSuperAdmin()],
    ], fn (array $item) => (bool) $item['show']));
@endphp
<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-100">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Platform Admin') - {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full font-sans text-slate-800 antialiased">
    <div class="flex min-h-screen">
        {{-- Desktop sidebar --}}
        <aside class="hidden w-64 shrink-0 flex-col bg-slate-900 text-slate-300 md:flex">
            <div class="flex h-16 items-center gap-2 border-b border-white/10 px-5">
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-blue-600 text-sm font-bold text-white">PA</span>
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-white">Platform Admin</p>
                    <p class="truncate text-xs text-slate-400">{{ optional($admin)->roleLabel() }}</p>
                </div>
            </div>

            <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4">
                @foreach ($adminLinks as $link)
                    <a href="{{ route($link['route']) }}" class="block rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs($link['active']) ? 'bg-white/10 text-white' : 'text-slate-300 hover:bg-white/5' }}">{{ $link['label'] }}</a>
                @endforeach
            </nav>

            <div class="border-t border-white/10 p-4 text-xs text-slate-400">
                <p class="truncate font-medium text-slate-200">{{ optional($admin)->name }}</p>
                <p class="truncate">{{ optional($admin)->email }}</p>
            </div>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="flex h-16 items-center justify-between gap-2 border-b border-slate-200 bg-white px-3 sm:gap-4 sm:px-4 md:px-8">
                <div class="flex min-w-0 flex-1 items-center gap-2">
                    <button type="button" id="admin-drawer-toggle"
                            class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 md:hidden"
                            aria-label="Open navigation menu" aria-controls="admin-drawer" aria-expanded="false">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    </button>
                    <p class="truncate text-sm font-semibold text-slate-900">@yield('heading', 'Platform Admin')</p>
                </div>
                <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                    <a href="{{ route('home') }}" class="hidden h-10 items-center rounded-lg border border-slate-300 px-3 text-sm font-medium text-slate-700 hover:bg-slate-50 sm:inline-flex">Main site</a>
                    <form method="POST" action="{{ route('admin.logout') }}">
                        @csrf
                        <button type="submit" class="h-10 rounded-lg bg-slate-900 px-3 text-sm font-medium text-white hover:bg-slate-700">Log out</button>
                    </form>
                </div>
            </header>

            <main class="min-w-0 flex-1 p-3 sm:p-4 md:p-8">
                @if (session('status'))
                    <div class="mb-6 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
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

    {{-- Mobile navigation drawer --}}
    <div id="admin-drawer" class="fixed inset-0 z-[70] hidden md:hidden" aria-hidden="true">
        <div class="absolute inset-0 bg-slate-900/50" data-drawer-close></div>
        <div class="relative flex h-full w-72 max-w-[85vw] flex-col bg-slate-900 text-slate-300 shadow-2xl"
             role="dialog" aria-modal="true" aria-label="Platform admin navigation">
            <div class="flex h-16 shrink-0 items-center justify-between gap-2 border-b border-white/10 px-4">
                <div class="flex min-w-0 items-center gap-2">
                    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-blue-600 text-sm font-bold text-white">PA</span>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-white">Platform Admin</p>
                        <p class="truncate text-xs text-slate-400">{{ optional($admin)->roleLabel() }}</p>
                    </div>
                </div>
                <button type="button" data-drawer-close
                        class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-slate-300 hover:bg-white/10 hover:text-white"
                        aria-label="Close navigation menu">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4">
                @foreach ($adminLinks as $link)
                    <a href="{{ route($link['route']) }}"
                       class="flex min-h-[44px] items-center rounded-lg px-3 py-2.5 text-sm font-medium {{ request()->routeIs($link['active']) ? 'bg-white/10 text-white' : 'text-slate-300 hover:bg-white/5' }}"
                       @if (request()->routeIs($link['active'])) aria-current="page" @endif>{{ $link['label'] }}</a>
                @endforeach
                <a href="{{ route('home') }}" class="flex min-h-[44px] items-center rounded-lg px-3 py-2.5 text-sm font-medium text-slate-300 hover:bg-white/5">Main site</a>
            </nav>

            <div class="shrink-0 border-t border-white/10 p-4 text-xs text-slate-400">
                <p class="truncate font-medium text-slate-200">{{ optional($admin)->name }}</p>
                <p class="truncate">{{ optional($admin)->email }}</p>
            </div>
        </div>
    </div>

    @include('partials.confirm-dialog')
    <script>
        (function () {
            var drawer = document.getElementById('admin-drawer');
            var toggle = document.getElementById('admin-drawer-toggle');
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
    @stack('scripts')
</body>
</html>
