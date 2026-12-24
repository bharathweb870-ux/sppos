@extends('layouts.app')

@section('title', 'Reports & analytics - '.$business->name)

@section('content')
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Reports & analytics</h1>
            <p class="mt-1 text-sm text-slate-500">Live performance for {{ $filters['from'] }} to {{ $filters['to'] }}.</p>
        </div>
        @if ($canExport)
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('reports.export', array_merge(request()->only(['from', 'to', 'branch_id']), ['report' => 'sales'])) }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Export sales</a>
                <a href="{{ route('reports.export', array_merge(request()->only(['from', 'to', 'branch_id']), ['report' => 'inventory'])) }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Export inventory</a>
            </div>
        @endif
    </div>

    @include('tenant.reports._nav')
    @include('tenant.reports._filters')

    <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Net sales</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($sales['total'] - $sales['refunded'], 2) }} {{ $currency }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ $sales['count'] }} sales &middot; avg {{ number_format($sales['average'], 2) }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Gross profit</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($finance['gross_profit'], 2) }} {{ $currency }}</p>
            <p class="mt-1 text-sm text-slate-500">COGS {{ number_format($finance['cogs'], 2) }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Net profit</p>
            <p class="mt-2 text-2xl font-semibold {{ $finance['net_profit'] < 0 ? 'text-red-600' : 'text-emerald-700' }}">{{ number_format($finance['net_profit'], 2) }} {{ $currency }}</p>
            <p class="mt-1 text-sm text-slate-500">Expenses {{ number_format($finance['expenses'], 2) }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Stock value at cost</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($inventoryTotals['cost'], 2) }} {{ $currency }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ number_format($inventoryTotals['quantity'], 3) }} units &middot; {{ $lowStockCount }} low stock</p>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:col-span-2">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-base font-semibold text-slate-900">Daily sales</h2>
                <a href="{{ route('reports.sales', request()->only(['from', 'to', 'branch_id'])) }}" class="text-sm font-medium text-slate-600 hover:underline">Sales report</a>
            </div>
            @php
                $chartDays = $daily->take(-14);
                $maxTotal = max(1, (float) ($chartDays->max('total') ?? 0));
            @endphp
            @if ($chartDays->isEmpty())
                <p class="py-8 text-center text-sm text-slate-500">No sales in this period.</p>
            @else
                <div class="flex h-48 items-end gap-2">
                    @foreach ($chartDays as $day)
                        <div class="flex min-w-0 flex-1 flex-col items-center gap-1" title="{{ $day['day'] }}: {{ number_format($day['total'], 2) }}">
                            <span class="text-[10px] text-slate-400">{{ number_format($day['total'], 0) }}</span>
                            <div class="w-full rounded-t bg-[#1769E8]" style="height: {{ max(4, round(($day['total'] / $maxTotal) * 150)) }}px"></div>
                            <span class="truncate text-[10px] text-slate-400">{{ \Carbon\Carbon::parse($day['day'])->format('d M') }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-base font-semibold text-slate-900">Payment methods</h2>
            @forelse ($payments as $payment)
                <div class="mb-2 flex items-center justify-between text-sm">
                    <span class="text-slate-600">{{ $payment['label'] }}</span>
                    <span class="font-medium text-slate-900">{{ number_format($payment['amount'], 2) }}</span>
                </div>
            @empty
                <p class="text-sm text-slate-500">No payments recorded.</p>
            @endforelse
            <a href="{{ route('reports.sales', request()->only(['from', 'to', 'branch_id'])) }}" class="mt-3 inline-block text-sm font-medium text-slate-600 hover:underline">View breakdown</a>
        </div>
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-base font-semibold text-slate-900">Top products</h2>
            @forelse ($topProducts as $item)
                <div class="flex items-center justify-between border-b border-slate-100 py-2 text-sm last:border-0">
                    <div>
                        <p class="font-medium text-slate-900">{{ $item['product_name'] }}</p>
                        <p class="text-xs text-slate-500">{{ $item['sku'] }} &middot; qty {{ number_format($item['quantity'], 3) }}</p>
                    </div>
                    <span class="font-medium text-slate-900">{{ number_format($item['revenue'], 2) }}</span>
                </div>
            @empty
                <p class="text-sm text-slate-500">No product sales in this period.</p>
            @endforelse
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-base font-semibold text-slate-900">Alerts summary</h2>
            <div class="space-y-3 text-sm">
                <div class="flex items-center justify-between">
                    <span class="text-slate-600">Low stock items</span>
                    <span class="font-semibold text-amber-700">{{ $lowStockCount }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-600">Customers with balance due</span>
                    <span class="font-semibold text-slate-900">{{ $outstanding->count() }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-600">Purchase orders in period</span>
                    <span class="font-semibold text-slate-900">{{ $purchases['count'] }}</span>
                </div>
            </div>
            <div class="mt-4 flex flex-wrap gap-2">
                <a href="{{ route('notifications.index') }}" class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-700">Open alerts</a>
                <a href="{{ route('reports.inventory', request()->only(['from', 'to', 'branch_id'])) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Inventory report</a>
            </div>
        </div>
    </div>
@endsection
