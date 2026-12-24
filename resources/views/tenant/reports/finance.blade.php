@extends('layouts.app')

@section('title', 'Finance report - '.$business->name)

@section('content')
    <div class="mb-4">
        <h1 class="text-2xl font-semibold text-slate-900">Finance report</h1>
        <p class="mt-1 text-sm text-slate-500">{{ $filters['from'] }} to {{ $filters['to'] }}</p>
    </div>

    @include('tenant.reports._nav')
    @include('tenant.reports._filters')

    <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-slate-500">Net sales</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($summary['net_sales'], 2) }} {{ $currency }}</p>
            <p class="mt-1 text-sm text-slate-500">Gross {{ number_format($summary['gross_sales'], 2) }} &middot; refunds {{ number_format($summary['refunds'], 2) }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-slate-500">Cost of goods sold</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($summary['cogs'], 2) }} {{ $currency }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-slate-500">Gross profit</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($summary['gross_profit'], 2) }} {{ $currency }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-slate-500">Net profit</p>
            <p class="mt-2 text-2xl font-semibold {{ $summary['net_profit'] < 0 ? 'text-red-600' : 'text-emerald-700' }}">{{ number_format($summary['net_profit'], 2) }} {{ $currency }}</p>
            <p class="mt-1 text-sm text-slate-500">Expenses {{ number_format($summary['expenses'], 2) }}</p>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-base font-semibold text-slate-900">Cash flow summary</h2>
            <div class="space-y-2 text-sm">
                <div class="flex justify-between"><span class="text-slate-600">Customer payments received</span><span class="font-medium text-slate-900">{{ number_format($summary['customer_payments'], 2) }}</span></div>
                <div class="flex justify-between"><span class="text-slate-600">Supplier payments made</span><span class="font-medium text-slate-900">{{ number_format($summary['supplier_payments'], 2) }}</span></div>
                <div class="flex justify-between"><span class="text-slate-600">Sales count</span><span class="font-medium text-slate-900">{{ $summary['sale_count'] }}</span></div>
                <div class="flex justify-between"><span class="text-slate-600">Average sale</span><span class="font-medium text-slate-900">{{ number_format($summary['average_sale'], 2) }}</span></div>
            </div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-base font-semibold text-slate-900">Tax summary</h2>
            <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="py-2">Rate</th><th class="py-2 text-right">Taxable</th><th class="py-2 text-right">Tax</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($taxes as $tax)
                        <tr>
                            <td class="py-2 text-slate-600">{{ number_format($tax['rate'], 2) }}%</td>
                            <td class="py-2 text-right text-slate-600">{{ number_format($tax['taxable'], 2) }}</td>
                            <td class="py-2 text-right font-medium text-slate-900">{{ number_format($tax['tax'], 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-4 text-center text-slate-500">No tax data.</td></tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </div>
    </div>
@endsection
