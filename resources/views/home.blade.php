<!DOCTYPE html>
<html lang="en" class="h-full scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SPPOS - Multi-Business POS System</title>
    <meta name="description" content="SPPOS is an all-in-one multi-business POS system for restaurants, retail, grocery, clothing, bakery and more.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body { font-family: 'Inter', ui-sans-serif, system-ui, sans-serif; }
        .hero-glow {
            background: radial-gradient(circle at 70% 40%, rgba(255, 107, 0, 0.18), transparent 45%),
                        radial-gradient(circle at 85% 70%, rgba(20, 115, 230, 0.12), transparent 40%);
        }
    </style>
</head>
<body class="min-h-full bg-white text-[#172033] antialiased">

@php
    $plans = collect();
    if (\Illuminate\Support\Facades\Schema::hasTable('subscription_plans')) {
        $plans = \App\Models\SubscriptionPlan::query()->where('is_active', true)->orderBy('monthly_price')->get();
    }
@endphp

<!-- Floating Header -->
<header id="site-header" class="fixed left-1/2 top-2 z-50 w-[calc(100%-1rem)] -translate-x-1/2 rounded-2xl bg-white shadow-lg ring-1 ring-slate-200/70 sm:top-4 sm:w-[min(1380px,calc(100%-2rem))]">
    <div class="flex h-[65px] items-center justify-between gap-2 px-3 sm:px-4 md:px-6">
        <a href="{{ url('/') }}" class="flex items-center gap-2">
            <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-[#FF6B00] text-white">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            </span>
            <span class="leading-tight">
                <span class="block text-lg font-bold text-[#0D1B6F]">SPPOS</span>
                <span class="block text-[10px] font-medium uppercase tracking-wide text-slate-500">Multi-Business POS</span>
            </span>
        </a>

        <nav class="hidden items-center gap-6 text-sm font-medium text-slate-700 md:flex">
            <a href="#home" class="hover:text-[#FF6B00]">Home</a>
            <a href="#features" class="hover:text-[#FF6B00]">Features</a>
            <a href="#business-types" class="hover:text-[#FF6B00]">Business Types</a>
            <a href="#pricing" class="hover:text-[#FF6B00]">Pricing</a>
            <a href="#faq" class="hover:text-[#FF6B00]">FAQ</a>
            <a href="#contact" class="hover:text-[#FF6B00]">Contact</a>
        </nav>

        <div class="flex items-center gap-2">
            <a href="{{ route('login') }}" class="hidden h-10 items-center gap-1 rounded-lg border border-slate-300 px-3 text-sm font-medium text-slate-700 hover:bg-slate-50 sm:inline-flex">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                Login
            </a>
            <a href="{{ route('register') }}" class="hidden h-10 items-center gap-1 rounded-lg bg-[#FF6B00] px-4 text-sm font-semibold text-white hover:bg-orange-600 sm:inline-flex">
                Get Started
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
            </a>
            <button id="menu-toggle" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-slate-300 text-slate-700 md:hidden" aria-label="Open menu" aria-controls="mobile-menu" aria-expanded="false">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
        </div>
    </div>

    <div id="mobile-menu" class="hidden max-h-[calc(100dvh-5.5rem)] overflow-y-auto border-t border-slate-200 px-4 py-3 md:hidden">
        <nav class="flex flex-col gap-1 text-sm font-medium text-slate-700">
            <a href="#home" class="flex min-h-[44px] items-center rounded-lg px-3 py-2 hover:bg-slate-50">Home</a>
            <a href="#features" class="flex min-h-[44px] items-center rounded-lg px-3 py-2 hover:bg-slate-50">Features</a>
            <a href="#business-types" class="flex min-h-[44px] items-center rounded-lg px-3 py-2 hover:bg-slate-50">Business Types</a>
            <a href="#pricing" class="flex min-h-[44px] items-center rounded-lg px-3 py-2 hover:bg-slate-50">Pricing</a>
            <a href="#faq" class="flex min-h-[44px] items-center rounded-lg px-3 py-2 hover:bg-slate-50">FAQ</a>
            <a href="#contact" class="flex min-h-[44px] items-center rounded-lg px-3 py-2 hover:bg-slate-50">Contact</a>
            <a href="{{ route('login') }}" class="flex min-h-[44px] items-center rounded-lg px-3 py-2 hover:bg-slate-50">Login</a>
            <a href="{{ route('register') }}" class="mt-1 flex min-h-[44px] items-center justify-center rounded-lg bg-[#FF6B00] px-3 py-2 font-semibold text-white hover:bg-orange-600">Get Started</a>
        </nav>
    </div>
</header>

<main id="home" class="pt-24">
    <!-- Hero -->
    <section class="hero-glow relative overflow-hidden bg-white">
        <div class="mx-auto grid max-w-7xl items-center gap-10 px-4 py-14 md:px-6 lg:grid-cols-2 lg:py-20">
            <div class="max-w-[650px]">
                <span class="inline-flex items-center gap-2 rounded-full bg-[#FFF1E7] px-4 py-1.5 text-sm font-medium text-[#FF6B00]">
                    <span>⚡</span> All-in-One POS for Every Business
                </span>
                <h1 class="mt-5 text-4xl font-extrabold leading-tight text-[#0D1B6F] sm:text-5xl lg:text-[62px]">
                    The Complete POS Solution for <span class="text-[#FF6B00]">Your Business</span>
                </h1>
                <p class="mt-5 text-lg leading-relaxed text-slate-600">
                    Run your business smoothly with our powerful, easy-to-use Multi-POS system. Perfect for restaurants, retail shops, bakeries, and more.
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <a href="{{ route('register') }}" class="inline-flex items-center gap-2 rounded-xl bg-[#FF6B00] px-6 py-3.5 text-base font-semibold text-white shadow-lg shadow-orange-500/25 hover:bg-orange-600">
                        Start Free Trial
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                    </a>
                    <a href="#features" class="inline-flex items-center gap-2 rounded-xl border-2 border-[#FF6B00] bg-white px-6 py-3.5 text-base font-semibold text-[#FF6B00] hover:bg-[#FFF1E7]">
                        <span class="text-lg">▶</span> Watch Demo
                    </a>
                </div>

                <div class="mt-8 flex items-center gap-4">
                    <div class="flex -space-x-3">
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-[#0D1B6F] text-xs font-bold text-white ring-2 ring-white">A</span>
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-[#1473E6] text-xs font-bold text-white ring-2 ring-white">B</span>
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-[#FF6B00] text-xs font-bold text-white ring-2 ring-white">C</span>
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-slate-400 text-xs font-bold text-white ring-2 ring-white">D</span>
                    </div>
                    <div>
                        <div class="flex gap-1 text-[#FF6B00]">
                            <span>★</span><span>★</span><span>★</span><span>★</span><span>★</span>
                        </div>
                        <p class="text-sm text-slate-600">Trusted by businesses using SPPOS</p>
                    </div>
                </div>
            </div>

            <div class="relative">
                <div class="absolute -right-6 -top-6 h-40 w-40 rounded-full bg-[#FFF1E7] blur-2xl"></div>
                <div class="absolute -bottom-10 -left-10 h-48 w-48 rounded-full bg-blue-100 blur-2xl"></div>

                <div class="relative rounded-2xl bg-white p-3 shadow-2xl ring-1 ring-slate-200">
                    <div class="overflow-hidden rounded-xl bg-slate-900">
                        <div class="flex items-center gap-2 bg-[#0D1B6F] px-4 py-2">
                            <span class="h-3 w-3 rounded-full bg-red-400"></span>
                            <span class="h-3 w-3 rounded-full bg-yellow-400"></span>
                            <span class="h-3 w-3 rounded-full bg-green-400"></span>
                            <span class="ml-3 text-xs font-medium text-white/80">SPPOS - Point of Sale</span>
                        </div>
                        <img src="{{ asset('images/home/sppos-desktop.png') }}" alt="SPPOS desktop POS dashboard preview" class="w-full" loading="eager">
                    </div>
                </div>

                <div class="absolute -bottom-8 -left-6 w-[150px] rounded-[28px] bg-slate-900 p-2 shadow-2xl ring-1 ring-slate-200 sm:w-[190px]">
                    <div class="overflow-hidden rounded-[22px] bg-white">
                        <img src="{{ asset('images/home/sppos-mobile.png') }}" alt="SPPOS mobile POS preview" class="w-full" loading="eager">
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Business Types -->
    <section id="business-types" class="bg-[#F8FAFC] py-14">
        <div class="mx-auto max-w-7xl px-4 md:px-6">
            <div class="flex flex-col gap-6 rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200 md:flex-row md:items-center md:p-8">
                <div class="md:w-1/3">
                    <h2 class="text-2xl font-bold text-[#0D1B6F] md:text-3xl">Perfect for Multiple Business Types</h2>
                    <p class="mt-2 text-slate-600">One system. Many possibilities.</p>
                    <div class="mt-4 hidden h-16 w-1 rounded-full bg-[#FF6B00] md:block"></div>
                </div>
                <div class="grid flex-1 grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
                    @php
                        $businessTypes = [
                            ['name' => 'Restaurant & Café', 'image' => 'restaurant.jpg', 'alt' => 'Restaurant food and dining'],
                            ['name' => 'Mobile Shop', 'image' => 'mobile.jpg', 'alt' => 'Smartphones and mobile accessories'],
                            ['name' => 'Grocery Store', 'image' => 'grocery.jpg', 'alt' => 'Fresh grocery produce'],
                            ['name' => 'Clothing Store', 'image' => 'clothing.jpg', 'alt' => 'Clothing retail display'],
                            ['name' => 'Bakery & Sweets', 'image' => 'bakery.jpg', 'alt' => 'Bakery bread and pastries'],
                            ['name' => 'Hardware Store', 'image' => 'hardware.jpg', 'alt' => 'Hardware tools and materials'],
                        ];
                    @endphp
                    @foreach ($businessTypes as $type)
                        <div class="group overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 transition hover:-translate-y-1 hover:shadow-md">
                            <img src="{{ asset('images/home/'.$type['image']) }}" alt="{{ $type['alt'] }}" class="h-24 w-full object-cover" loading="lazy">
                            <p class="px-2 py-3 text-center text-xs font-semibold text-slate-700">{{ $type['name'] }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <!-- Features -->
    <section id="features" class="py-16">
        <div class="mx-auto max-w-7xl px-4 md:px-6">
            <div class="text-center">
                <h2 class="text-3xl font-bold text-[#0D1B6F] md:text-4xl">Powerful Features</h2>
                <div class="mx-auto mt-3 flex items-center justify-center gap-3">
                    <span class="h-0.5 w-12 bg-[#FF6B00]"></span>
                    <span class="h-0.5 w-12 bg-[#FF6B00]"></span>
                </div>
            </div>

            <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @php
                    $features = [
                        ['title' => 'Fast & Easy Checkout', 'desc' => 'Complete sales in seconds with barcode scanning.', 'color' => 'bg-orange-100 text-[#FF6B00]', 'icon' => 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z'],
                        ['title' => 'Advanced Reports', 'desc' => 'Get detailed insights into your business.', 'color' => 'bg-blue-100 text-[#1473E6]', 'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'],
                        ['title' => 'Smart Inventory', 'desc' => 'Track stock and avoid out-of-stock situations.', 'color' => 'bg-green-100 text-green-600', 'icon' => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4'],
                        ['title' => 'Multi-Branch Support', 'desc' => 'Manage multiple branches from one dashboard.', 'color' => 'bg-purple-100 text-purple-600', 'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
                        ['title' => 'Secure & Reliable', 'desc' => 'Keep your business data protected.', 'color' => 'bg-teal-100 text-teal-600', 'icon' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
                        ['title' => '24/7 Support', 'desc' => 'Get assistance whenever you need it.', 'color' => 'bg-orange-100 text-[#FF6B00]', 'icon' => 'M18.364 5.636l-3.536 3.536m0 5.657l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192l-3.536 3.536M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-5 0a4 4 0 11-8 0 4 4 0 018 0z'],
                    ];
                @endphp
                @foreach ($features as $feature)
                    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm transition hover:-translate-y-1 hover:shadow-md">
                        <span class="inline-flex h-12 w-12 items-center justify-center rounded-xl {{ $feature['color'] }}">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $feature['icon'] }}"></path></svg>
                        </span>
                        <h3 class="mt-4 text-lg font-bold text-slate-900">{{ $feature['title'] }}</h3>
                        <p class="mt-2 text-sm text-slate-600">{{ $feature['desc'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- Dark CTA Banner -->
    <section class="px-4 py-8 md:px-6">
        <div class="mx-auto max-w-7xl overflow-hidden rounded-3xl bg-gradient-to-r from-[#0D1B6F] to-[#1a2f8f] p-8 text-white shadow-xl md:p-10">
            <div class="grid items-center gap-8 md:grid-cols-3">
                <div>
                    <h3 class="text-2xl font-bold md:text-3xl">Join businesses that trust SPPOS</h3>
                    <p class="mt-2 text-sm text-blue-100">Built for modern business operations.</p>
                </div>
                <div class="flex flex-wrap items-center gap-6 md:justify-center">
                    <div class="flex items-center gap-2 text-sm">
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-white/10">🏢</span>
                        Multiple Business Types
                    </div>
                    <div class="flex items-center gap-2 text-sm">
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-white/10">📍</span>
                        Multi-Branch Management
                    </div>
                    <div class="flex items-center gap-2 text-sm">
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-white/10">🔒</span>
                        Secure Business Operations
                    </div>
                </div>
                <div class="md:text-right">
                    <a href="{{ route('register') }}" class="inline-flex items-center gap-2 rounded-xl bg-[#FF6B00] px-6 py-3.5 text-base font-semibold text-white hover:bg-orange-600">
                        Get Started Today
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- Why Choose -->
    <section class="bg-[#F8FAFC] py-16">
        <div class="mx-auto max-w-7xl px-4 md:px-6">
            <h2 class="text-3xl font-bold text-[#0D1B6F] md:text-4xl">Why Choose SPPOS?</h2>
            <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @php
                    $reasons = [
                        'One platform for different industries.',
                        'Easy-to-use checkout.',
                        'Separate admin and cashier interfaces.',
                        'Multi-branch management.',
                        'Inventory and sales tracking.',
                        'Business reporting.',
                    ];
                @endphp
                @foreach ($reasons as $reason)
                    <div class="flex items-start gap-3 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#FFF1E7] text-[#FF6B00]">✓</span>
                        <p class="text-sm font-medium text-slate-700">{{ $reason }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- Admin Dashboard Preview -->
    <section class="py-16">
        <div class="mx-auto max-w-7xl px-4 md:px-6">
            <div class="grid items-center gap-10 lg:grid-cols-2">
                <div>
                    <h2 class="text-3xl font-bold text-[#0D1B6F] md:text-4xl">Admin Dashboard Preview</h2>
                    <p class="mt-4 text-slate-600">
                        Get a clear view of your business with sales overview, revenue cards, charts, recent transactions and branch performance.
                    </p>
                    <ul class="mt-6 space-y-3 text-sm text-slate-700">
                        <li class="flex items-center gap-2"><span class="text-[#FF6B00]">●</span> Sales overview and revenue cards</li>
                        <li class="flex items-center gap-2"><span class="text-[#FF6B00]">●</span> Sales charts and trends</li>
                        <li class="flex items-center gap-2"><span class="text-[#FF6B00]">●</span> Recent transactions</li>
                        <li class="flex items-center gap-2"><span class="text-[#FF6B00]">●</span> Branch performance</li>
                    </ul>
                </div>
                <div class="rounded-2xl bg-white p-3 shadow-2xl ring-1 ring-slate-200">
                    <img src="{{ asset('images/home/sppos-desktop.png') }}" alt="SPPOS admin dashboard preview" class="w-full rounded-xl" loading="lazy">
                </div>
            </div>
        </div>
    </section>

    <!-- Industry Features -->
    <section class="bg-[#F8FAFC] py-16">
        <div class="mx-auto max-w-7xl px-4 md:px-6">
            <h2 class="text-3xl font-bold text-[#0D1B6F] md:text-4xl">Industry-Specific Features</h2>
            <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-5">
                @php
                    $industries = [
                        ['title' => 'Mobile / Computer Shops', 'desc' => 'IMEI, serial numbers, repairs and warranties.'],
                        ['title' => 'Restaurants', 'desc' => 'KOT, tables, waiters and takeaway.'],
                        ['title' => 'Grocery', 'desc' => 'Barcode, batches and expiry tracking.'],
                        ['title' => 'Clothing', 'desc' => 'Size and colour variants.'],
                        ['title' => 'Bakery', 'desc' => 'Production, ingredients and wastage.'],
                    ];
                @endphp
                @foreach ($industries as $industry)
                    <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                        <h3 class="text-sm font-bold text-slate-900">{{ $industry['title'] }}</h3>
                        <p class="mt-2 text-xs text-slate-600">{{ $industry['desc'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- Pricing -->
    <section id="pricing" class="py-16">
        <div class="mx-auto max-w-7xl px-4 md:px-6">
            <div class="text-center">
                <h2 class="text-3xl font-bold text-[#0D1B6F] md:text-4xl">Pricing Plans</h2>
                <p class="mt-3 text-slate-600">Choose the plan that fits your business.</p>
            </div>
            <div class="mt-10 grid gap-6 md:grid-cols-3">
                @foreach ($plans as $plan)
                    <div class="flex flex-col rounded-2xl border border-slate-200 bg-white p-6 shadow-sm transition hover:-translate-y-1 hover:shadow-md {{ $plan->slug === 'professional' ? 'ring-2 ring-[#FF6B00]' : '' }}">
                        <h3 class="text-xl font-bold text-slate-900">{{ $plan->name }}</h3>
                        <p class="mt-1 text-sm text-slate-600">{{ $plan->description }}</p>
                        <div class="mt-5">
                            <span class="text-4xl font-extrabold text-[#0D1B6F]">${{ number_format((float) $plan->monthly_price, 0) }}</span>
                            <span class="text-sm text-slate-500">/month</span>
                        </div>
                        <p class="mt-1 text-xs text-slate-500">${{ number_format((float) $plan->annual_price, 0) }} billed annually</p>
                        <ul class="mt-6 space-y-2 text-sm text-slate-700">
                            <li>Up to {{ $plan->max_branches }} branches</li>
                            <li>Up to {{ $plan->max_employees }} employees</li>
                            <li>Up to {{ number_format($plan->max_products) }} products</li>
                            @if (is_array($plan->features))
                                @foreach ($plan->features as $feature)
                                    <li class="capitalize">{{ str_replace('_', ' ', $feature) }}</li>
                                @endforeach
                            @endif
                        </ul>
                        <a href="{{ route('register') }}" class="mt-6 inline-flex justify-center rounded-xl bg-[#FF6B00] px-5 py-3 text-sm font-semibold text-white hover:bg-orange-600">
                            Get Started
                        </a>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- FAQ -->
    <section id="faq" class="bg-[#F8FAFC] py-16">
        <div class="mx-auto max-w-3xl px-4 md:px-6">
            <h2 class="text-center text-3xl font-bold text-[#0D1B6F] md:text-4xl">Frequently Asked Questions</h2>
            <div class="mt-8 space-y-4">
                @php
                    $faqs = [
                        ['q' => 'What is SPPOS?', 'a' => 'SPPOS is a multi-business POS system for sales, inventory, staff and reporting.'],
                        ['q' => 'Which business types are supported?', 'a' => 'Restaurants, mobile shops, grocery, clothing, bakery, hardware and more.'],
                        ['q' => 'Can I manage multiple branches?', 'a' => 'Yes. You can manage multiple branches from one dashboard.'],
                        ['q' => 'Is my data secure?', 'a' => 'Yes. Business data is kept separate per business.'],
                    ];
                @endphp
                @foreach ($faqs as $faq)
                    <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                        <h3 class="font-bold text-slate-900">{{ $faq['q'] }}</h3>
                        <p class="mt-2 text-sm text-slate-600">{{ $faq['a'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- Final CTA -->
    <section class="py-16 text-center">
        <div class="mx-auto max-w-3xl px-4 md:px-6">
            <h2 class="text-3xl font-bold text-[#0D1B6F] md:text-4xl">Ready to Simplify Your Business?</h2>
            <p class="mt-3 text-slate-600">Start using SPPOS today.</p>
            <div class="mt-6 flex flex-wrap justify-center gap-3">
                <a href="{{ route('register') }}" class="rounded-xl bg-[#FF6B00] px-6 py-3.5 font-semibold text-white hover:bg-orange-600">Start Free Trial</a>
                <a href="{{ route('login') }}" class="rounded-xl border border-slate-300 px-6 py-3.5 font-semibold text-slate-700 hover:bg-slate-50">Login</a>
            </div>
        </div>
    </section>
</main>

<!-- Footer -->
<footer id="contact" class="border-t border-slate-200 bg-[#0D1B6F] text-white">
    <div class="mx-auto grid max-w-7xl gap-8 px-4 py-12 md:grid-cols-4 md:px-6">
        <div>
            <div class="flex items-center gap-2">
                <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-[#FF6B00] text-white">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                </span>
                <span class="text-lg font-bold">SPPOS</span>
            </div>
            <p class="mt-3 text-sm text-blue-100">Multi-business POS system for modern businesses.</p>
        </div>
        <div>
            <h4 class="font-semibold">Product</h4>
            <ul class="mt-3 space-y-2 text-sm text-blue-100">
                <li><a href="#features" class="hover:text-white">Features</a></li>
                <li><a href="#pricing" class="hover:text-white">Pricing</a></li>
                <li><a href="#business-types" class="hover:text-white">Business Types</a></li>
            </ul>
        </div>
        <div>
            <h4 class="font-semibold">Support</h4>
            <ul class="mt-3 space-y-2 text-sm text-blue-100">
                <li><a href="#faq" class="hover:text-white">FAQ</a></li>
                <li><a href="{{ route('login') }}" class="hover:text-white">Login</a></li>
                <li><a href="{{ route('register') }}" class="hover:text-white">Get Started</a></li>
            </ul>
        </div>
        <div>
            <h4 class="font-semibold">Legal</h4>
            <ul class="mt-3 space-y-2 text-sm text-blue-100">
                <li><a href="#" class="hover:text-white">Terms</a></li>
                <li><a href="#" class="hover:text-white">Privacy Policy</a></li>
            </ul>
        </div>
    </div>
    <div class="border-t border-white/10 py-4 text-center text-xs text-blue-200">
        &copy; {{ date('Y') }} SPPOS. All rights reserved.
    </div>
</footer>

<script>
    document.getElementById('menu-toggle')?.addEventListener('click', function () {
        var menu = document.getElementById('mobile-menu');
        if (!menu) return;
        var hidden = menu.classList.toggle('hidden');
        this.setAttribute('aria-expanded', hidden ? 'false' : 'true');
    });
    document.querySelectorAll('#mobile-menu a').forEach(function (link) {
        link.addEventListener('click', function () {
            document.getElementById('mobile-menu')?.classList.add('hidden');
            document.getElementById('menu-toggle')?.setAttribute('aria-expanded', 'false');
        });
    });
</script>
</body>
</html>