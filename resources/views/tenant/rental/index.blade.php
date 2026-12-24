@extends('layouts.app')
@section('title', 'Rentals - '.$business->name)
@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-semibold text-slate-900">Rentals</h1>
    @if ($tenantContext->hasPermission('rental.book'))
        <a href="{{ route('rental.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">New booking</a>
    @endif
</div>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Asset</th><th class="px-4 py-3">Customer</th><th class="px-4 py-3">Period</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Total</th><th class="px-4 py-3"></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($bookings as $b)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $b->asset?->name }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $b->customer?->name ?? '-' }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $b->start_at->format('Y-m-d H:i') }} to {{ $b->end_at->format('Y-m-d H:i') }}</td>
                    <td class="px-4 py-3"><span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">{{ $b->status }}</span></td>
                    <td class="px-4 py-3 text-right text-slate-700">{{ number_format((float)$b->rental_total,2) }}</td>
                    <td class="px-4 py-3 text-right"><a href="{{ route('rental.show', $b) }}" class="text-sm font-medium text-slate-700 hover:underline">View</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No rentals.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
