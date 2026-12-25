@extends('layouts.pos')

@section('title', 'Held sales - '.$business->name)

@section('content')
    <div class="mx-auto w-full max-w-4xl">
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <a href="{{ route('pos.index') }}" class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-white text-kd-primary shadow-sm ring-1 ring-kd-outline/25 transition hover:bg-kd-surface-low" aria-label="Back to point of sale">
                    <span class="material-symbols-outlined">arrow_back</span>
                </a>
                <div>
                    <h1 class="text-2xl font-extrabold text-kd-on-surface">Held sales</h1>
                    <p class="text-sm text-kd-secondary-text">Resume a parked sale to continue the checkout.</p>
                </div>
            </div>
        </div>

        <div class="space-y-3">
            @forelse ($held as $item)
                @php $items = (array) ($item->cart['items'] ?? []); @endphp
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-kd-outline/25 bg-white p-4 shadow-sm">
                    <div class="flex items-center gap-3">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-kd-primary-soft/15 text-kd-primary">
                            <span class="material-symbols-outlined">pause_circle</span>
                        </span>
                        <div>
                            <p class="font-bold text-kd-on-surface">
                                {{ $item->note ?: 'Held sale' }}
                                <span class="ml-1 rounded-full bg-kd-surface-low px-2 py-0.5 text-xs font-semibold text-kd-secondary-text">{{ count($items) }} product{{ count($items) === 1 ? '' : 's' }}</span>
                            </p>
                            <p class="mt-1 text-xs text-kd-secondary-text">
                                {{ $item->branch?->name }} &middot; {{ $item->user?->name }} &middot; {{ $item->created_at?->format('Y-m-d H:i') }}
                            </p>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('pos.held.resume', $item) }}" data-confirm="Resume this held sale? It replaces the current cart.">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-1 rounded-full bg-kd-primary-soft px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:opacity-90">
                            <span class="material-symbols-outlined text-[18px]">play_arrow</span>
                            Resume
                        </button>
                    </form>
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-kd-outline/40 bg-white p-8 text-center">
                    <span class="material-symbols-outlined text-[36px] text-kd-secondary-text/50">pause_circle</span>
                    <p class="mt-1 text-sm font-semibold text-kd-secondary-text">No held sales for your branches.</p>
                </div>
            @endforelse
        </div>
    </div>
@endsection
