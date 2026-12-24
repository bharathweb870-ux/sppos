@extends('layouts.app')

@section('title', 'Stock history - '.$business->name)

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('inventory.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Inventory</a>
            <h1 class="mt-1 text-2xl font-semibold text-slate-900">Stock history</h1>
            <p class="mt-1 text-sm text-slate-500">Every stock change: sales, returns, purchases, transfers and manual adjustments.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('inventory.movements') }}" class="mb-4 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-4 lg:grid-cols-7">
        <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search product or SKU"
               class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none lg:col-span-2">
        <select name="branch_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <option value="">All branches</option>
            @foreach ($branches as $branch)
                <option value="{{ $branch->id }}" @selected((string) $filters['branch_id'] === (string) $branch->id)>{{ $branch->name }}</option>
            @endforeach
        </select>
        <select name="warehouse_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <option value="">All warehouses</option>
            @foreach ($warehouses as $warehouse)
                <option value="{{ $warehouse->id }}" @selected((string) $filters['warehouse_id'] === (string) $warehouse->id)>{{ $warehouse->name }}</option>
            @endforeach
        </select>
        <select name="type" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <option value="all" @selected($filters['type'] === 'all')>All types</option>
            @foreach ($types as $value => $label)
                <option value="{{ $value }}" @selected($filters['type'] === $value)>{{ $value === 'damaged' ? 'Stock write-off' : $label }}</option>
            @endforeach
        </select>
        <input type="date" name="from" value="{{ $filters['from'] }}" title="From date"
               class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        <input type="date" name="to" value="{{ $filters['to'] }}" title="To date"
               class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        <div class="flex gap-2">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Filter</button>
            <a href="{{ route('inventory.movements') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Reset</a>
        </div>
    </form>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Time</th>
                    <th class="px-4 py-3">Branch</th>
                    <th class="px-4 py-3">Warehouse</th>
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3">Type</th>
                    <th class="px-4 py-3 text-right">Change</th>
                    <th class="px-4 py-3">Reason</th>
                    <th class="px-4 py-3">User</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($movements as $movement)
                    <tr>
                        <td class="px-4 py-3 text-slate-600">{{ $movement->created_at?->format('Y-m-d H:i') }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $movement->branch?->name }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $movement->warehouse?->name ?? '-' }}</td>
                        <td class="px-4 py-3 font-medium text-slate-900">{{ $movement->product?->name ?? 'Deleted product' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $types[$movement->type] ?? $movement->type }}</td>
                        <td class="px-4 py-3 text-right font-medium {{ (float) $movement->quantity_change < 0 ? 'text-red-600' : 'text-emerald-700' }}">
                            {{ (float) $movement->quantity_change > 0 ? '+' : '' }}{{ rtrim(rtrim(number_format((float) $movement->quantity_change, 3), '0'), '.') }}
                        </td>
                        <td class="px-4 py-3 text-slate-500">{{ $movement->reason ?: '-' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $movement->user?->name ?? '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500">No stock movements found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $movements->links() }}</div>
@endsection
