@extends('layouts.pos')

@section('title', 'Held sales - '.$business->name)

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('pos.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Back to point of sale</a>
            <h1 class="mt-1 text-2xl font-semibold text-slate-900">Held sales</h1>
            <p class="mt-1 text-sm text-slate-500">Resume a parked sale to continue the checkout.</p>
        </div>
    </div>

    <div class="space-y-3">
        @forelse ($held as $item)
            @php $items = (array) ($item->cart['items'] ?? []); @endphp
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <div>
                    <p class="font-medium text-slate-900">
                        {{ $item->note ?: 'Held sale' }}
                        <span class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-normal text-slate-600">{{ count($items) }} product{{ count($items) === 1 ? '' : 's' }}</span>
                    </p>
                    <p class="mt-1 text-xs text-slate-500">
                        {{ $item->branch?->name }} &middot; {{ $item->user?->name }} &middot; {{ $item->created_at?->format('Y-m-d H:i') }}
                    </p>
                </div>
                <form method="POST" action="{{ route('pos.held.resume', $item) }}" data-confirm="Resume this held sale? It replaces the current cart.">
                    @csrf
                    <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Resume</button>
                </form>
            </div>
        @empty
            <div class="rounded-2xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">
                No held sales for your branches.
            </div>
        @endforelse
    </div>
@endsection
