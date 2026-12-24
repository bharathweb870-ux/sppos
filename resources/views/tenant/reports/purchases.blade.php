@extends('layouts.app')

@section('title', 'Purchases report - '.$business->name)

@section('content')
    <div class="mb-4">
        <h1 class="text-2xl font-semibold text-slate-900">Purchases report</h1>
        <p class="mt-1 text-sm text-slate-500">{{ $filters['from'] }} to {{ $filters['to'] }}</p>
    </div>

    @include('tenant.reports._nav')
    @include('tenant.reports._filters')

    <div class="mb-4 grid gap-4 sm:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-slate-500">Purchase orders</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ $summary['count'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-slate-500">Total</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($summary['total'], 2) }} {{ $currency }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-slate-500">Paid</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($summary['paid'], 2) }} {{ $currency }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-slate-500">Balance due</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($summary['due'], 2) }} {{ $currency }}</p>
        </div>
    </div>

    <div class="mb-4 flex flex-wrap gap-2">
        @foreach ($summary['status'] as $status => $data)
            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-700">
                {{ ucfirst(str_replace('_', ' ', $status)) }}: {{ $data['count'] }} &middot; {{ number_format($data['total'], 2) }}
            </span>
        @endforeach
    </div>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">PO number</th>
                    <th class="px-4 py-3">Date</th>
                    <th class="px-4 py-3">Branch</th>
                    <th class="px-4 py-3">Supplier</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Total</th>
                    <th class="px-4 py-3 text-right">Paid</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($rows as $order)
                    <tr>
                        <td class="px-4 py-3"><a href="{{ route('purchase-orders.show', $order) }}" class="font-medium text-slate-900 hover:underline">{{ $order->po_number }}</a></td>
                        <td class="px-4 py-3 text-slate-600">{{ $order->created_at?->format('Y-m-d H:i') }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $order->branch?->name }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $order->supplier?->name ?? '-' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ ucfirst(str_replace('_', ' ', $order->status)) }}</td>
                        <td class="px-4 py-3 text-right font-medium text-slate-900">{{ number_format((float) $order->total, 2) }}</td>
                        <td class="px-4 py-3 text-right text-slate-600">{{ number_format((float) $order->paid_amount, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No purchase orders found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
