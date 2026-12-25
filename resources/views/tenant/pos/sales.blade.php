@extends('layouts.pos')

@section('title', 'Sales history - '.$business->name)

@section('content')
    <div class="mx-auto w-full max-w-6xl">
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <a href="{{ route('pos.index') }}" class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-white text-kd-primary shadow-sm ring-1 ring-kd-outline/25 transition hover:bg-kd-surface-low" aria-label="Back to POS">
                    <span class="material-symbols-outlined">arrow_back</span>
                </a>
                <div>
                    <h1 class="text-2xl font-extrabold text-kd-on-surface">Sales History</h1>
                    <p class="text-sm text-kd-secondary-text">{{ $sales->total() }} sales found. Open a sale to view or reprint its receipt.</p>
                </div>
            </div>
            @if ($tenantContext->hasPermission('sales.create'))
                <a href="{{ route('pos.index') }}" class="inline-flex items-center gap-1 rounded-full bg-kd-primary-soft px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:opacity-90">
                    <span class="material-symbols-outlined text-[18px]">add</span>
                    New sale
                </a>
            @endif
        </div>

        <form method="GET" action="{{ route('pos.sales') }}" class="mb-4 grid gap-3 rounded-2xl border border-kd-outline/25 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-4">
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Invoice or customer"
                   class="rounded-lg border border-kd-outline/30 bg-kd-surface-low px-3 py-2 text-sm focus:border-kd-primary-soft focus:bg-white focus:outline-none lg:col-span-2">
            @if ($branches->count() > 1)
                <select name="branch_id" class="rounded-lg border border-kd-outline/30 bg-kd-surface-low px-3 py-2 text-sm focus:border-kd-primary-soft focus:bg-white focus:outline-none">
                    <option value="">All branches</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected((string) $filters['branch_id'] === (string) $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            @endif
            <input type="date" name="from" value="{{ $filters['from'] }}" title="From date"
                   class="rounded-lg border border-kd-outline/30 bg-kd-surface-low px-3 py-2 text-sm focus:border-kd-primary-soft focus:bg-white focus:outline-none">
            <input type="date" name="to" value="{{ $filters['to'] }}" title="To date"
                   class="rounded-lg border border-kd-outline/30 bg-kd-surface-low px-3 py-2 text-sm focus:border-kd-primary-soft focus:bg-white focus:outline-none">
            <div class="flex gap-2 sm:col-span-2 lg:col-span-4">
                <button type="submit" class="rounded-full bg-kd-primary px-5 py-2 text-sm font-bold text-white hover:opacity-90">Filter</button>
                <a href="{{ route('pos.sales') }}" class="rounded-full border border-kd-outline/30 bg-white px-5 py-2 text-sm font-semibold text-kd-secondary-text hover:bg-kd-surface-low">Reset</a>
            </div>
        </form>

        <div class="overflow-x-auto rounded-2xl border border-kd-outline/25 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-kd-outline/20 text-sm">
                <thead class="bg-kd-surface-low text-left text-[11px] uppercase tracking-wider text-kd-secondary-text">
                    <tr>
                        <th class="px-4 py-3">Invoice</th>
                        <th class="px-4 py-3">Date</th>
                        <th class="px-4 py-3">Branch</th>
                        <th class="px-4 py-3">Cashier</th>
                        <th class="px-4 py-3">Customer</th>
                        <th class="px-4 py-3 text-right">Total</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-kd-outline/15">
                    @forelse ($sales as $sale)
                        @php
                            $badge = match ($sale->status) {
                                'completed' => 'bg-emerald-50 text-emerald-700',
                                'partially_refunded' => 'bg-amber-50 text-amber-700',
                                default => 'bg-red-50 text-red-700',
                            };
                        @endphp
                        <tr class="hover:bg-kd-surface-low/60">
                            <td class="px-4 py-3 font-bold text-kd-on-surface">
                                <a href="{{ route('sales.show', $sale) }}" class="hover:text-kd-primary hover:underline">{{ $sale->invoice_number }}</a>
                            </td>
                            <td class="px-4 py-3 text-kd-secondary-text">{{ $sale->sold_at?->format('Y-m-d H:i') }}</td>
                            <td class="px-4 py-3 text-kd-secondary-text">{{ $sale->branch?->name }}</td>
                            <td class="px-4 py-3 text-kd-secondary-text">{{ $sale->user?->name }}</td>
                            <td class="px-4 py-3 text-kd-secondary-text">{{ $sale->customer?->name ?? 'Walk-in' }}</td>
                            <td class="px-4 py-3 text-right font-bold text-kd-on-surface">{{ number_format((float) $sale->total, 2) }}</td>
                            <td class="px-4 py-3">
                                <span class="rounded-full px-2 py-0.5 text-xs font-bold capitalize {{ $badge }}">{{ str_replace('_', ' ', $sale->status) }}</span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex justify-end gap-3">
                                    <a href="{{ route('sales.show', $sale) }}" class="text-sm font-bold text-kd-secondary-text hover:text-kd-primary hover:underline">Details</a>
                                    <a href="{{ route('sales.receipt', $sale) }}" class="text-sm font-bold text-kd-primary hover:underline">Receipt</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-8 text-center text-kd-secondary-text">No sales yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $sales->links() }}</div>
    </div>
@endsection
