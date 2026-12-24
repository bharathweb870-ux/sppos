@extends('layouts.guest')

@section('title', 'Admin verification - '.config('app.name'))

@section('content')
    <span class="mb-2 inline-block rounded-full bg-slate-900 px-3 py-1 text-xs font-medium text-white">Platform Admin</span>
    <h1 class="text-xl font-semibold text-slate-900">Enter your one-time code</h1>
    <p class="mt-1 text-sm text-slate-600">
        We sent a 6-digit code to <span class="font-medium text-slate-900">{{ $email }}</span>. The code expires in 10 minutes.
    </p>

    @if ($errors->any())
        <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.mfa.verify') }}" class="mt-6 space-y-4">
        @csrf
        <div>
            <label for="code" class="block text-sm font-medium text-slate-700">Verification code</label>
            <input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autofocus autocomplete="one-time-code"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-center text-lg tracking-[0.4em] focus:border-slate-900 focus:outline-none">
        </div>
        <button type="submit" class="w-full rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-700">
            Verify and sign in
        </button>
    </form>

    <p class="mt-4 text-center text-sm text-slate-500">
        <a href="{{ route('admin.login') }}" class="font-medium text-slate-900 underline">Start again</a>
    </p>
    <p class="mt-2 text-xs text-slate-500">Local development: the mail driver is <code>log</code>. The code is written to <code>storage/logs/laravel.log</code>.</p>
@endsection
