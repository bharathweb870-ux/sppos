@extends('layouts.guest')

@section('title', 'Sign in - '.config('app.name'))

@section('content')
    <h1 class="text-xl font-semibold text-[#0D1B6F]">Sign in</h1>
    <p class="mt-1 text-sm text-slate-500">Enter the email and password for your account.</p>

    @if ($errors->any())
        <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ url('/login') }}" class="mt-6 space-y-4">
        @csrf

        <div>
            <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
            <input id="email" name="email" type="email" required value="{{ old('email') }}" autofocus
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#FF6B00] focus:outline-none">
        </div>

        <div>
            <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
            <input id="password" name="password" type="password" required autocomplete="current-password"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#FF6B00] focus:outline-none">
        </div>

        <div class="flex items-center justify-between">
            <label class="flex items-center gap-2 text-sm text-slate-600">
                <input type="checkbox" name="remember" value="1" class="rounded border-slate-300">
                Remember me
            </label>
            <a href="{{ route('password.request') }}" class="text-sm font-medium text-[#FF6B00] underline">Forgot password?</a>
        </div>

        <button type="submit" class="w-full rounded-lg bg-[#FF6B00] px-4 py-2.5 text-sm font-semibold text-white hover:bg-orange-600">
            Sign in
        </button>
    </form>

    <p class="mt-4 text-center text-sm text-slate-500">
        New business?
        <a href="{{ route('register') }}" class="font-medium text-[#FF6B00] underline">Create a workspace</a>
    </p>
@endsection
