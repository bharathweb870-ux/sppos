@extends('layouts.app')

@section('title', 'Sales report - '.$business->name)

@section('content')
    <div class="mb-4">
        <h1 class="text-2xl font-semibold text-slate-900">Sales report</h1>
        <p class="mt-1 text-sm text-slate-500">{{ $filters['from'] }} to {{ $filters['to'] }}</p>
    </div>

    @include('tenant.reports._nav')
    @include('tenant.reports._filters')

    <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-slate-500">Sales</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ $metrics['count'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-slate-500">Gross sales</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($metrics['total'], 2) }} {{ $currency }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-slate-500">Net sales / Net paid</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($metrics['net_sales'], 2) }} / {{ number_format($metrics['net_paid'], 2) }} {{ $currency }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-slate-500">Discounts / Tax</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($metrics['discounts'], 2) }} / {{ number_format($metrics['tax'], 2) }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-slate-500">Refunded / Due</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($metrics['refunded'], 2) }} / {{ number_format($metrics['due'], 2) }}</p>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-base font-semibold text-slate-900">Payment methods</h2>
            @forelse ($payments as $payment)
                <div class="flex items-center justify-between border-b border-slate-100 py-2 text-sm last:border-0">
                    <span class="text-slate-600">{{ $payment['label'] }} ({{ $payment['count'] }})</span>
                    <span class="font-medium text-slate-900">{{ number_format($payment['amount'], 2) }}</span>
                </div>
            @empty
                <p class="text-sm text-slate-500">No payments.</p>
            @endforelse
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-base font-semibold text-slate-900">Sales by branch</h2>
            @forelse ($byBranch as $branchRow)
                <div class="flex items-center justify-between border-b border-slate-100 py-2 text-sm last:border-0">
                    <span class="text-slate-600">{{ $branchRow['branch_name'] }} ({{ $branchRow['count'] }})</span>
                    <span class="font-medium text-slate-900">{{ number_format($branchRow['total'], 2) }}</span>
                </div>
            @empty
                <p class="text-sm text-slate-500">No sales.</p>
            @endforelse
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-base font-semibold text-slate-900">Tax collected</h2>
            @forelse ($taxes as $tax)
                <div class="flex items-center justify-between border-b border-slate-100 py-2 text-sm last:border-0">
                    <span class="text-slate-600">{{ number_format($tax['rate'], 2) }}%</span>
                    <span class="font-medium text-slate-900">{{ number_format($tax['tax'], 2) }}</span>
                </div>
            @empty
                <p class="text-sm text-slate-500">No tax data.</p>
            @endforelse
        </div>
    </div>

    <div class="mt-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="mb-3 text-base font-semibold text-slate-900">Top products</h2>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-3 py-2">Product</th><th class="px-3 py-2">SKU</th><th class="px-3 py-2 text-right">Quantity</th><th class="px-3 py-2 text-right">Revenue</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($topProducts as $item)
                        <tr>
                            <td class="px-3 py-2 font-medium text-slate-900">{{ $item['product_name'] }}</td>
                            <td class="px-3 py-2 text-slate-600">{{ $item['sku'] }}</td>
                            <td class="px-3 py-2 text-right text-slate-600">{{ number_format($item['quantity'], 3) }}</td>
                            <td class="px-3 py-2 text-right font-medium text-slate-900">{{ number_format($item['revenue'], 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-3 py-6 text-center text-slate-500">No product sales.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-4 overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Invoice</th>
                    <th class="px-4 py-3">Date</th>
                    <th class="px-4 py-3">Branch</th>
                    <th class="px-4 py-3">Customer</th>
                    <th class="px-4 py-3">Cashier</th>
                    <th class="px-4 py-3 text-right">Total</th>
                    <th class="px-4 py-3 text-right">Paid</th>
                    <th class="px-4 py-3 text-right">Due</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($sales as $sale)
                    <tr>
                        <td class="px-4 py-3"><a href="{{ route('sales.show', $sale) }}" class="font-medium text-slate-900 hover:underline">{{ $sale->invoice_number }}</a></td>
                        <td class="px-4 py-3 text-slate-600">{{ $sale->sold_at?->format('Y-m-d H:i') }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $sale->branch?->name }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $sale->customer?->name ?? 'Walk-in' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $sale->user?->name }}</td>
                        <td class="px-4 py-3 text-right font-medium text-slate-900">{{ number_format((float) $sale->total, 2) }}</td>
                        <td class="px-4 py-3 text-right text-slate-600">{{ number_format((float) $sale->paid_total, 2) }}</td>
                        <td class="px-4 py-3 text-right text-slate-600">{{ number_format((float) $sale->due_total, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500">No sales found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
