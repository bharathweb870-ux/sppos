@extends('layouts.guest')

@section('title', 'Choose business - '.config('app.name'))

@section('content')
    <h1 class="text-xl font-semibold text-slate-900">Choose a business</h1>
    <p class="mt-1 text-sm text-slate-500">You can open any business where you have an active membership.</p>

    @if ($errors->any())
        <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mt-6 space-y-3">
        @forelse ($memberships as $membership)
            <form method="POST" action="{{ route('businesses.switch', $membership->business) }}"
                  class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 px-4 py-3">
                @csrf
                <div class="min-w-0">
                    <p class="truncate font-medium text-slate-900">{{ $membership->business->name }}</p>
                    <p class="text-xs text-slate-500">{{ $membership->business->currency }} &middot; {{ $membership->business->timezone }}</p>
                </div>
                <button type="submit" class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-slate-700">
                    Open
                </button>
            </form>
        @empty
            <div class="rounded-xl border border-dashed border-slate-300 px-4 py-8 text-center text-sm text-slate-500">
                You have no active business membership.
                <a href="{{ route('register') }}" class="font-medium text-slate-900 underline">Create a business</a>
            </div>
        @endforelse
    </div>
@endsection
