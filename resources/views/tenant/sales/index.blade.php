@extends('layouts.app')

@section('title', 'Sales management - '.$business->name)

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Sales management</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $sales->total() }} sales found. View, filter and manage all branch sales.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($tenantContext->hasPermission('reports.view'))
                <a href="{{ route('reports.sales', array_filter(['from' => $filters['from'], 'to' => $filters['to'], 'branch_id' => $filters['branch_id']])) }}"
                   class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Sales reports</a>
            @endif
            @if ($tenantContext->hasPermission('sales.create'))
                <a href="{{ route('pos.index') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Open POS</a>
            @endif
        </div>
    </div>

    <form method="GET" action="{{ route('sales.index') }}" class="mb-4 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-4">
        <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Invoice or customer"
               class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none lg:col-span-2">

        @if ($branches->count() > 1)
            <select name="branch_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                <option value="">All branches</option>
                @foreach ($branches as $branch)
                    <option value="{{ $branch->id }}" @selected((string) $filters['branch_id'] === (string) $branch->id)>{{ $branch->name }}</option>
                @endforeach
            </select>
        @endif

        <select name="cashier_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <option value="">All cashiers</option>
            @foreach ($cashiers as $cashier)
                <option value="{{ $cashier->id }}" @selected((string) $filters['cashier_id'] === (string) $cashier->id)>{{ $cashier->name }}</option>
            @endforeach
        </select>

        <select name="method" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <option value="">All payment methods</option>
            @foreach ($methods as $value => $label)
                <option value="{{ $value }}" @selected($filters['method'] === $value)>{{ $label }}</option>
            @endforeach
        </select>

        <select name="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <option value="">Any sale status</option>
            @foreach (['completed' => 'Completed', 'partially_refunded' => 'Partially refunded', 'refunded' => 'Refunded'] as $value => $label)
                <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
            @endforeach
        </select>

        <select name="payment" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            <option value="">Any payment status</option>
            <option value="paid" @selected($filters['payment'] === 'paid')>Paid</option>
            <option value="due" @selected($filters['payment'] === 'due')>Payment due</option>
        </select>

        <input type="date" name="from" value="{{ $filters['from'] }}" title="From date"
               class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        <input type="date" name="to" value="{{ $filters['to'] }}" title="To date"
               class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">

        <div class="flex gap-2 sm:col-span-2 lg:col-span-4">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Filter</button>
            <a href="{{ route('sales.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Reset</a>
        </div>
    </form>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Invoice</th>
                    <th class="px-4 py-3">Date</th>
                    <th class="px-4 py-3">Branch</th>
                    <th class="px-4 py-3">Cashier</th>
                    <th class="px-4 py-3">Customer</th>
                    <th class="px-4 py-3">Payment</th>
                    <th class="px-4 py-3 text-right">Total</th>
                    <th class="px-4 py-3 text-right">Due</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($sales as $sale)
                    @php
                        $badge = match ($sale->status) {
                            'completed' => 'bg-emerald-50 text-emerald-700',
                            'partially_refunded' => 'bg-amber-50 text-amber-700',
                            default => 'bg-red-50 text-red-700',
                        };
                        $statusLabel = str_replace('_', ' ', $sale->status);
                    @endphp
                    <tr>
                        <td class="px-4 py-3 font-medium text-slate-900">
                            <a href="{{ route('sales.show', $sale) }}" class="hover:underline">{{ $sale->invoice_number }}</a>
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ $sale->sold_at?->format('Y-m-d H:i') }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $sale->branch?->name }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $sale->user?->name }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $sale->customer?->name ?? 'Walk-in' }}</td>
                        <td class="px-4 py-3 text-slate-600">
                            {{ $sale->payments->map(fn ($payment) => $methods[$payment->method] ?? $payment->method)->unique()->join(', ') ?: '-' }}
                        </td>
                        <td class="px-4 py-3 text-right font-medium text-slate-900">{{ number_format((float) $sale->total, 2) }}</td>
                        <td class="px-4 py-3 text-right {{ (float) $sale->due_total > 0 ? 'text-amber-700' : 'text-slate-500' }}">{{ number_format((float) $sale->due_total, 2) }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium capitalize {{ $badge }}">{{ $statusLabel }}</span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex justify-end gap-3">
                                <a href="{{ route('sales.show', $sale) }}" class="text-sm font-medium text-slate-700 hover:underline">Details</a>
                                <a href="{{ route('sales.receipt', $sale) }}" class="text-sm font-medium text-slate-700 hover:underline">Receipt</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="px-4 py-8 text-center text-slate-500">No sales match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $sales->links() }}</div>
@endsection
