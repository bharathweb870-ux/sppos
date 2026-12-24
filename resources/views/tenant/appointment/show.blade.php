@extends('layouts.app')
@section('title', 'Appointment - '.$business->name)
@section('content')
@php $a = $appointment; @endphp
<div class="mb-4">
    <a href="{{ route('appointment.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Appointments</a>
    <h1 class="mt-1 text-2xl font-semibold text-slate-900">Appointment #{{ $a->id }}</h1>
    <p class="text-sm text-slate-500">{{ $a->status }} &middot; {{ $a->start_at->format('Y-m-d H:i') }} - {{ $a->end_at->format('H:i') }}</p>
</div>
@if (session('status'))<div class="mb-4 rounded-lg bg-emerald-50 px-4 py-2 text-sm text-emerald-700">{{ session('status') }}</div>@endif
<div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
    <div class="lg:col-span-2 space-y-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2 text-sm">
                <div><dt class="text-slate-500">Customer</dt><dd class="font-medium text-slate-900">{{ $a->customer?->name ?? '-' }}</dd></div>
                <div><dt class="text-slate-500">Staff</dt><dd class="font-medium text-slate-900">{{ $a->staff?->name }}</dd></div>
                <div><dt class="text-slate-500">Service</dt><dd class="font-medium text-slate-900">{{ $a->service?->name ?? '-' }}</dd></div>
                <div><dt class="text-slate-500">Duration</dt><dd class="font-medium text-slate-900">{{ $a->duration_minutes }} min</dd></div>
                <div><dt class="text-slate-500">Price</dt><dd class="font-medium text-slate-900">{{ number_format((float)$a->price,2) }}</dd></div>
                <div><dt class="text-slate-500">Paid</dt><dd class="font-medium text-slate-900">{{ number_format((float)$a->paid_amount,2) }}</dd></div>
            </dl>
            @if($a->notes)<p class="mt-3 text-sm text-slate-500">{{ $a->notes }}</p>@endif
        </div>
    </div>
    <div class="space-y-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-lg font-semibold text-slate-900">Actions</h2>
            <div class="space-y-2">
                @if ($tenantContext->hasPermission('appointment.reschedule'))
                <form method="POST" action="{{ route('appointment.reschedule', $a) }}" class="flex gap-2">
                    @csrf
                    <input name="start_at" type="datetime-local" required class="flex-1 rounded-lg border border-slate-300 px-2 py-1 text-sm">
                    <button class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-semibold text-white hover:bg-slate-700">Reschedule</button>
                </form>
                @endif
                @if ($tenantContext->hasPermission('appointment.cancel') && !in_array($a->status, ['cancelled','completed','no_show']))
                <form method="POST" action="{{ route('appointment.cancel', $a) }}">
                    @csrf
                    <input name="reason" placeholder="Reason" required class="w-full rounded-lg border border-slate-300 px-2 py-1 text-sm">
                    <button class="mt-2 w-full rounded-lg bg-red-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-red-700">Cancel</button>
                </form>
                @endif
                @if ($tenantContext->hasPermission('appointment.manage'))
                <form method="POST" action="{{ route('appointment.no-show', $a) }}">@csrf<button class="w-full rounded-lg bg-amber-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-amber-700">Mark no-show</button></form>
                @endif
                @if ($tenantContext->hasPermission('appointment.payments.record'))
                <form method="POST" action="{{ route('appointment.payments.store', $a) }}" class="flex gap-2">
                    @csrf
                    <input name="amount" type="number" step="0.01" placeholder="Amount" required class="flex-1 rounded-lg border border-slate-300 px-2 py-1 text-sm">
                    <button class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-semibold text-white hover:bg-slate-700">Pay</button>
                </form>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
