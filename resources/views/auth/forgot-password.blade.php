@extends('layouts.guest')

@section('title', 'Forgot password - '.config('app.name'))

@section('content')
    <h1 class="text-xl font-semibold text-slate-900">Forgot your password?</h1>
    <p class="mt-1 text-sm text-slate-500">Enter your email. We will send you a reset link.</p>

    @if ($errors->any())
        <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-4">
        @csrf
        <div>
            <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
            <input id="email" name="email" type="email" required value="{{ old('email') }}" autofocus
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>

        <button type="submit" class="w-full rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-700">
            Send reset link
        </button>
    </form>

    <p class="mt-4 text-center text-sm text-slate-500">
        <a href="{{ route('login') }}" class="font-medium text-slate-900 underline">Back to sign in</a>
    </p>
@endsection
