@extends('layouts.app')

@section('title', 'Inventory report - '.$business->name)

@section('content')
    <div class="mb-4">
        <h1 class="text-2xl font-semibold text-slate-900">Inventory valuation report</h1>
        <p class="mt-1 text-sm text-slate-500">Current stock value by branch.</p>
    </div>

    @include('tenant.reports._nav')
    @include('tenant.reports._filters')

    <div class="mb-4 grid gap-4 sm:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-slate-500">Total quantity</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($totals['quantity'], 3) }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-slate-500">Value at cost</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($totals['cost'], 2) }} {{ $currency }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-slate-500">Value at retail</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($totals['retail'], 2) }} {{ $currency }}</p>
        </div>
    </div>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Branch</th>
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3">SKU</th>
                    <th class="px-4 py-3 text-right">Quantity</th>
                    <th class="px-4 py-3 text-right">Cost</th>
                    <th class="px-4 py-3 text-right">Selling</th>
                    <th class="px-4 py-3 text-right">Value at cost</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($rows as $row)
                    <tr>
                        <td class="px-4 py-3 text-slate-600">{{ $row['branch_name'] }}</td>
                        <td class="px-4 py-3 font-medium text-slate-900">{{ $row['product_name'] }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $row['sku'] }}</td>
                        <td class="px-4 py-3 text-right {{ $row['low_stock_threshold'] > 0 && $row['quantity'] <= $row['low_stock_threshold'] ? 'font-semibold text-amber-700' : 'text-slate-600' }}">
                            {{ number_format($row['quantity'], 3) }} {{ $row['unit'] }}
                        </td>
                        <td class="px-4 py-3 text-right text-slate-600">{{ number_format($row['cost_price'], 2) }}</td>
                        <td class="px-4 py-3 text-right text-slate-600">{{ number_format($row['selling_price'], 2) }}</td>
                        <td class="px-4 py-3 text-right font-medium text-slate-900">{{ number_format($row['cost_value'], 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No stock records found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
