@extends('layouts.app')
@section('title', 'Rental booking - '.$business->name)
@section('content')
@php $b = $booking; @endphp
<div class="mb-4">
    <a href="{{ route('rental.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Rentals</a>
    <h1 class="mt-1 text-2xl font-semibold text-slate-900">Rental booking #{{ $b->id }}</h1>
    <p class="text-sm text-slate-500">{{ $b->status }}</p>
</div>
@if (session('status'))<div class="mb-4 rounded-lg bg-emerald-50 px-4 py-2 text-sm text-emerald-700">{{ session('status') }}</div>@endif
<div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
    <div class="lg:col-span-2 space-y-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2 text-sm">
                <div><dt class="text-slate-500">Asset</dt><dd class="font-medium text-slate-900">{{ $b->asset?->name }}</dd></div>
                <div><dt class="text-slate-500">Customer</dt><dd class="font-medium text-slate-900">{{ $b->customer?->name ?? '-' }}</dd></div>
                <div><dt class="text-slate-500">Period</dt><dd class="font-medium text-slate-900">{{ $b->start_at->format('Y-m-d H:i') }} to {{ $b->end_at->format('Y-m-d H:i') }}</dd></div>
                <div><dt class="text-slate-500">Rate</dt><dd class="font-medium text-slate-900">{{ $b->rate_type }} @ {{ number_format((float)$b->rate,2) }}</dd></div>
                <div><dt class="text-slate-500">Rental total</dt><dd class="font-medium text-slate-900">{{ number_format((float)$b->rental_total,2) }}</dd></div>
                <div><dt class="text-slate-500">Deposit</dt><dd class="font-medium text-slate-900">{{ number_format((float)$b->deposit_amount,2) }}</dd></div>
                <div><dt class="text-slate-500">Paid</dt><dd class="font-medium text-slate-900">{{ number_format((float)$b->paid_amount,2) }}</dd></div>
            </dl>
        </div>
        @if ($b->returns->count())
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-lg font-semibold text-slate-900">Returns</h2>
            @foreach ($b->returns as $r)
                <p class="text-sm text-slate-700">{{ $r->returned_at->format('Y-m-d H:i') }} - damage {{ number_format((float)$r->damage_charges,2) }}, late fee {{ number_format((float)$r->late_fee,2) }}, refund {{ number_format((float)$r->deposit_refund,2) }}, final {{ number_format((float)$r->final_total,2) }}</p>
            @endforeach
        </div>
        @endif
    </div>
    <div class="space-y-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-lg font-semibold text-slate-900">Actions</h2>
            <div class="space-y-2">
                @if ($tenantContext->hasPermission('rental.checkout') && $b->status === 'reserved')
                <form method="POST" action="{{ route('rental.checkout', $b) }}">@csrf<button class="w-full rounded-lg bg-blue-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-blue-700">Checkout</button></form>
                @endif
                @if ($tenantContext->hasPermission('rental.return') && in_array($b->status, ['reserved','checked_out']))
                <form method="POST" action="{{ route('rental.return', $b) }}" class="space-y-2">
                    @csrf
                    <input name="condition_in" placeholder="Condition in" class="w-full rounded-lg border border-slate-300 px-2 py-1 text-sm">
                    <input name="damage_charges" type="number" step="0.01" placeholder="Damage charges" class="w-full rounded-lg border border-slate-300 px-2 py-1 text-sm">
                    <input name="late_fee" type="number" step="0.01" placeholder="Late fee" class="w-full rounded-lg border border-slate-300 px-2 py-1 text-sm">
                    <input name="deposit_refund" type="number" step="0.01" placeholder="Deposit refund" class="w-full rounded-lg border border-slate-300 px-2 py-1 text-sm">
                    <button class="w-full rounded-lg bg-emerald-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-emerald-700">Process return</button>
                </form>
                @endif
                @if ($tenantContext->hasPermission('rental.cancel') && !in_array($b->status, ['returned','cancelled']))
                <form method="POST" action="{{ route('rental.cancel', $b) }}">
                    @csrf
                    <input name="reason" placeholder="Reason" required class="w-full rounded-lg border border-slate-300 px-2 py-1 text-sm">
                    <button class="mt-2 w-full rounded-lg bg-red-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-red-700">Cancel</button>
                </form>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
