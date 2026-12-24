<!DOCTYPE html>
<html lang="en" class="h-full">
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
    </style>
</head>
<body class="min-h-full bg-gradient-to-b from-white to-[#FFF1E7] font-sans text-[#172033] antialiased">
    <div class="flex min-h-screen flex-col items-center justify-center px-3 py-8 sm:px-4 sm:py-10">
        <a href="{{ route('home') }}" class="mb-6 flex items-center gap-2">
            <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-[#FF6B00] text-white">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            </span>
            <span class="leading-tight">
                <span class="block text-lg font-bold text-[#0D1B6F]">SPPOS</span>
                <span class="block text-[10px] font-medium uppercase tracking-wide text-slate-500">Multi-Business POS</span>
            </span>
        </a>

        <div class="w-full @yield('card-width', 'max-w-md') rounded-2xl border border-slate-200 bg-white p-5 shadow-lg sm:p-8">
            @if (session('status'))
                <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                    {{ session('status') }}
                </div>
            @endif

            @yield('content')
        </div>

        <p class="mt-6 text-xs text-slate-500">Local development build. Demo data is not production data.</p>
    </div>
</body>
</html>
