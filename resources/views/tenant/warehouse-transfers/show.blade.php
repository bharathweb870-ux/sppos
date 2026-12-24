@extends('layouts.app')
@section('title', 'Transfer '.$transfer->transfer_number.' - '.$business->name)
@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <a href="{{ route('warehouse-transfers.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Warehouse transfers</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">Transfer {{ $transfer->transfer_number }}</h1>
        <p class="mt-1 text-sm text-slate-500">{{ $transfer->fromWarehouse?->name }} &rarr; {{ $transfer->toWarehouse?->name }} &middot; Status: <span class="font-medium text-slate-700">{{ ucwords(str_replace('_', ' ', $transfer->status)) }}</span></p>
    </div>
    <div class="flex flex-wrap gap-2">
        @if ($transfer->status === \App\Models\WarehouseTransfer::STATUS_DRAFT && $tenantContext->hasPermission('inventory.transfer'))
            <form method="POST" action="{{ route('warehouse-transfers.submit', $transfer) }}">@csrf<button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Submit</button></form>
        @endif
        @if ($transfer->status === \App\Models\WarehouseTransfer::STATUS_PENDING_APPROVAL && $tenantContext->hasPermission('inventory.approve'))
            <form method="POST" action="{{ route('warehouse-transfers.approve', $transfer) }}">@csrf<button class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Approve</button></form>
        @endif
        @if (in_array($transfer->status, [\App\Models\WarehouseTransfer::STATUS_APPROVED], true) && $tenantContext->hasPermission('inventory.transfer'))
            <form method="POST" action="{{ route('warehouse-transfers.dispatch', $transfer) }}">@csrf<button class="rounded-lg bg-amber-500 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-600">Dispatch stock</button></form>
        @endif
        @if ($transfer->status === \App\Models\WarehouseTransfer::STATUS_RECEIVED && $tenantContext->hasPermission('inventory.transfer'))
            <form method="POST" action="{{ route('warehouse-transfers.complete', $transfer) }}">@csrf<button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Complete transfer</button></form>
        @endif
        @if (in_array($transfer->status, [\App\Models\WarehouseTransfer::STATUS_DRAFT, \App\Models\WarehouseTransfer::STATUS_PENDING_APPROVAL], true) && $tenantContext->hasPermission('inventory.transfer'))
            <form method="POST" action="{{ route('warehouse-transfers.cancel', $transfer) }}" data-confirm="Cancel this transfer?">@csrf<button class="rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50">Cancel</button></form>
        @endif
    </div>
</div>

<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <tr><th class="px-4 py-3">Product</th><th class="px-4 py-3 text-right">Quantity</th><th class="px-4 py-3 text-right">Dispatched</th><th class="px-4 py-3 text-right">Received</th><th class="px-4 py-3">Discrepancy note</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach ($transfer->items as $item)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $item->product?->name ?? 'Product #'.$item->product_id }}</td>
                    <td class="px-4 py-3 text-right">{{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }}</td>
                    <td class="px-4 py-3 text-right">{{ $item->dispatched_quantity !== null ? rtrim(rtrim(number_format((float) $item->dispatched_quantity, 3), '0'), '.') : '-' }}</td>
                    <td class="px-4 py-3 text-right">{{ $item->received_quantity !== null ? rtrim(rtrim(number_format((float) $item->received_quantity, 3), '0'), '.') : '-' }}</td>
                    <td class="px-4 py-3 text-slate-500">{{ $item->discrepancy_note ?: '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

@if ($transfer->status === \App\Models\WarehouseTransfer::STATUS_DISPATCHED && $tenantContext->hasPermission('inventory.transfer'))
    <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-semibold text-slate-900">Receive stock</h2>
        <p class="mt-1 text-sm text-slate-500">Enter the quantity actually received. Discrepancies are recorded against the transfer.</p>
        <form method="POST" action="{{ route('warehouse-transfers.receive', $transfer) }}" class="mt-4 space-y-3">
            @csrf
            @foreach ($transfer->items as $item)
                <div class="grid gap-3 sm:grid-cols-3">
                    <p class="text-sm font-medium text-slate-800">{{ $item->product?->name }} (sent {{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }})</p>
                    <div>
                        <label class="block text-xs text-slate-500">Received quantity</label>
                        <input name="received[{{ $item->id }}]" type="number" step="0.001" min="0" value="{{ $item->quantity }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500">Discrepancy note</label>
                        <input name="discrepancy_note[{{ $item->id }}]" type="text" value="{{ $item->discrepancy_note }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </div>
                </div>
            @endforeach
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Confirm receipt</button>
        </form>
    </section>
@endif

@if ($transfer->note)
    <p class="mt-4 text-sm text-slate-600">Note: {{ $transfer->note }}</p>
@endif
@endsection
