@extends('layouts.app')
@section('title', 'Appointment services - '.$business->name)
@section('content')
<h1 class="mb-4 text-2xl font-semibold text-slate-900">Appointment services</h1>
@if ($tenantContext->hasPermission('appointment.services.manage'))
<form method="POST" action="{{ route('appointment.services.store') }}" class="mb-4 grid grid-cols-1 gap-2 sm:grid-cols-6">
    @csrf
    <input name="name" placeholder="Name" required class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
    <input name="duration_minutes" type="number" value="30" required class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
    <input name="price" type="number" step="0.01" placeholder="Price" class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
    <input name="deposit_amount" type="number" step="0.01" placeholder="Deposit" class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
    <input name="tax_rate" type="number" step="0.01" placeholder="Tax %" class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
    <button class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-semibold text-white hover:bg-slate-700">Add</button>
</form>
@endif
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Name</th><th class="px-4 py-3">Duration</th><th class="px-4 py-3 text-right">Price</th><th class="px-4 py-3 text-right">Deposit</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($services as $s)
                <tr><td class="px-4 py-3 font-medium text-slate-900">{{ $s->name }}</td><td class="px-4 py-3 text-slate-600">{{ $s->duration_minutes }} min</td><td class="px-4 py-3 text-right text-slate-700">{{ number_format((float)$s->price,2) }}</td><td class="px-4 py-3 text-right text-slate-700">{{ number_format((float)$s->deposit_amount,2) }}</td></tr>
            @empty
                <tr><td colspan="4" class="px-4 py-8 text-center text-slate-500">No services.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
