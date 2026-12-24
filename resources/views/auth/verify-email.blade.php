@extends('layouts.guest')

@section('title', 'Verify email - '.config('app.name'))

@section('content')
    <h1 class="text-xl font-semibold text-slate-900">Verify your email</h1>
    <p class="mt-2 text-sm text-slate-600">
        We sent a verification link to <span class="font-medium text-slate-900">{{ auth()->user()->email }}</span>.
        Open the link in that email to activate your workspace.
    </p>

    <form method="POST" action="{{ route('verification.send') }}" class="mt-6">
        @csrf
        <button type="submit" class="w-full rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-700">
            Send the link again
        </button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-3">
        @csrf
        <button type="submit" class="w-full rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
            Log out
        </button>
    </form>

    <p class="mt-4 text-xs text-slate-500">
        Local development: the mail driver is <code>log</code>. The verification link is written to
        <code>storage/logs/laravel.log</code>.
    </p>
@endsection
