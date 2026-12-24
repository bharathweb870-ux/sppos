@extends('layouts.app')

@section('title', 'Purchase orders - '.$business->name)

@section('content')
    @php
        $statusBadge = [
            'draft' => 'bg-slate-100 text-slate-600',
            'partially_received' => 'bg-amber-50 text-amber-700',
            'received' => 'bg-emerald-50 text-emerald-700',
            'cancelled' => 'bg-red-50 text-red-700',
        ];
    @endphp

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Purchase orders</h1>
            <p class="mt-1 text-sm text-slate-500">Receive stock from suppliers. Receiving a purchase order adds the quantities to the branch stock.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('suppliers.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Suppliers</a>
            @if ($tenantContext->hasPermission('purchases.create'))
                <a href="{{ route('purchase-orders.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">New purchase order</a>
            @endif
        </div>
    </div>

    <form method="GET" action="{{ route('purchase-orders.index') }}" class="mb-4 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-5">
        <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search PO number or supplier"
               class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none sm:col-span-2">
        <select name="branch_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <option value="">All branches</option>
            @foreach ($branches as $branch)
                <option value="{{ $branch->id }}" @selected((string) $filters['branch_id'] === (string) $branch->id)>{{ $branch->name }}</option>
            @endforeach
        </select>
        <select name="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <option value="all" @selected($filters['status'] === 'all')>All statuses</option>
            <option value="draft" @selected($filters['status'] === 'draft')>Draft</option>
            <option value="partially_received" @selected($filters['status'] === 'partially_received')>Partially received</option>
            <option value="received" @selected($filters['status'] === 'received')>Received</option>
            <option value="cancelled" @selected($filters['status'] === 'cancelled')>Cancelled</option>
        </select>
        <div class="flex gap-2">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Filter</button>
            <a href="{{ route('purchase-orders.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Reset</a>
        </div>
    </form>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">PO number</th>
                    <th class="px-4 py-3">Supplier</th>
                    <th class="px-4 py-3">Branch</th>
                    <th class="px-4 py-3 text-right">Total ({{ $business->currency }})</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Created</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($orders as $order)
                    <tr>
                        <td class="px-4 py-3 font-medium text-slate-900">{{ $order->po_number }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $order->supplier?->name ?? '-' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $order->branch?->name }}</td>
                        <td class="px-4 py-3 text-right text-slate-700">{{ number_format((float) $order->total, 2) }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium capitalize {{ $statusBadge[$order->status] ?? 'bg-slate-100 text-slate-600' }}">{{ str_replace('_', ' ', $order->status) }}</span>
                        </td>
                        <td class="px-4 py-3 text-slate-500">{{ $order->created_at?->format('Y-m-d') }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('purchase-orders.show', $order) }}" class="text-sm font-medium text-slate-700 hover:underline">Open</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No purchase orders yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $orders->links() }}</div>
@endsection
