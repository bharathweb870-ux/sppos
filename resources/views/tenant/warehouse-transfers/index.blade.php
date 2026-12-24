@extends('layouts.app')
@section('title', 'Warehouse transfers - '.$business->name)
@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <a href="{{ route('inventory.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Inventory</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">Warehouse transfers</h1>
        <p class="mt-1 text-sm text-slate-500">Draft, approve, dispatch and receive stock between warehouses. Destination stock increases only after receipt.</p>
    </div>
    <div class="flex gap-2">
        <a href="{{ route('warehouses.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Warehouses</a>
        @if ($tenantContext->hasPermission('inventory.transfer'))
            <a href="{{ route('warehouse-transfers.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">New transfer</a>
        @endif
    </div>
</div>
<form method="GET" class="mb-4 flex flex-wrap gap-2">
    <select name="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm" onchange="this.form.submit()">
        <option value="all" @selected($status === 'all')>All statuses</option>
        @foreach ($statuses as $value => $label)
            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
        @endforeach
    </select>
</form>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <tr><th class="px-4 py-3">Transfer</th><th class="px-4 py-3">From</th><th class="px-4 py-3">To</th><th class="px-4 py-3">Items</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($transfers as $transfer)
                <tr>
                    <td class="px-4 py-3 font-mono text-xs font-medium text-slate-900">{{ $transfer->transfer_number }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $transfer->fromWarehouse?->name }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $transfer->toWarehouse?->name }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $transfer->items_count }}</td>
                    <td class="px-4 py-3"><span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">{{ $statuses[$transfer->status] ?? $transfer->status }}</span></td>
                    <td class="px-4 py-3 text-right"><a href="{{ route('warehouse-transfers.show', $transfer) }}" class="text-sm font-medium text-slate-700 hover:underline">Open</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No warehouse transfers yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $transfers->links() }}</div>
@endsection
