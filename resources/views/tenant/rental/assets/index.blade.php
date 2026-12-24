@extends('layouts.app')
@section('title', 'Rental assets - '.$business->name)
@section('content')
<h1 class="mb-4 text-2xl font-semibold text-slate-900">Rental assets</h1>
@if ($tenantContext->hasPermission('rental.assets.manage'))
<form method="POST" action="{{ route('rental.assets.store') }}" class="mb-4 grid grid-cols-1 gap-2 sm:grid-cols-6">
    @csrf
    <input name="asset_code" placeholder="Code" required class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
    <input name="name" placeholder="Name" required class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
    <input name="serial_number" placeholder="Serial" class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
    <input name="daily_rate" type="number" step="0.01" placeholder="Daily rate" class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
    <input name="deposit_amount" type="number" step="0.01" placeholder="Deposit" class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
    <button class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-semibold text-white hover:bg-slate-700">Add</button>
</form>
<form method="POST" action="{{ route('rental.categories.store') }}" class="mb-4 flex gap-2">
    @csrf
    <input name="name" placeholder="New category" required class="rounded-lg border border-slate-300 px-2 py-1 text-sm">
    <button class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">Add category</button>
</form>
@endif
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Code</th><th class="px-4 py-3">Name</th><th class="px-4 py-3">Serial</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Daily rate</th><th class="px-4 py-3 text-right">Deposit</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($assets as $a)
                <tr><td class="px-4 py-3 font-medium text-slate-900">{{ $a->asset_code }}</td><td class="px-4 py-3 text-slate-600">{{ $a->name }}</td><td class="px-4 py-3 text-slate-600">{{ $a->serial_number }}</td><td class="px-4 py-3 text-slate-600">{{ $a->status }}</td><td class="px-4 py-3 text-right text-slate-700">{{ number_format((float)$a->daily_rate,2) }}</td><td class="px-4 py-3 text-right text-slate-700">{{ number_format((float)$a->deposit_amount,2) }}</td></tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No assets.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
