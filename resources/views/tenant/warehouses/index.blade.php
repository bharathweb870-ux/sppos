@extends('layouts.app')
@section('title', 'Warehouses - '.$business->name)
@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <a href="{{ route('inventory.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Inventory</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">Warehouses &amp; locations</h1>
        <p class="mt-1 text-sm text-slate-500">Storage facilities linked to your branches, with bins for stock placement.</p>
    </div>
    <div class="flex gap-2">
        @if ($tenantContext->hasPermission('inventory.view'))
            <a href="{{ route('warehouse-transfers.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Warehouse transfers</a>
        @endif
        @if ($tenantContext->hasPermission('warehouses.create'))
            <a href="{{ route('warehouses.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add warehouse</a>
        @endif
    </div>
</div>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <tr><th class="px-4 py-3">Warehouse</th><th class="px-4 py-3">Code</th><th class="px-4 py-3">Branch</th><th class="px-4 py-3">Locations</th><th class="px-4 py-3 text-right">Total stock</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($warehouses as $warehouse)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $warehouse->name }}<div class="text-xs text-slate-500">{{ $warehouse->address }}</div></td>
                    <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ $warehouse->code }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $warehouse->branch?->name }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $warehouse->locations->pluck('code')->implode(', ') ?: '-' }}</td>
                    <td class="px-4 py-3 text-right text-slate-700">{{ rtrim(rtrim(number_format((float) ($stockTotals[$warehouse->id] ?? 0), 3), '0'), '.') }}</td>
                    <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $warehouse->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $warehouse->is_active ? 'Active' : 'Inactive' }}</span></td>
                    <td class="px-4 py-3 text-right">@if ($tenantContext->hasPermission('warehouses.edit'))<a href="{{ route('warehouses.edit', $warehouse) }}" class="text-sm font-medium text-slate-700 hover:underline">Edit</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No warehouses yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
