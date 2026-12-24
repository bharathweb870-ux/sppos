@extends('layouts.admin')

@section('title', 'Payments - Platform Admin')
@section('heading', 'Subscription payments')

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Subscription payments</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $payments->total() }} payments found.</p>
        </div>
        <a href="{{ route('admin.payments.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Record payment</a>
    </div>

    <form method="GET" action="{{ route('admin.payments.index') }}" class="mb-5 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-5">
        <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Invoice, reference or business"
               class="rounded-lg border border-slate-300 px-3 py-2 text-sm lg:col-span-2">
        <select name="status" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
            <option value="">All statuses</option>
            @foreach ($statuses as $value => $label)
                <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
        <div class="flex gap-2">
            <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="w-full rounded-lg border border-slate-300 px-2 py-2 text-sm">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Filter</button>
        </div>
    </form>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-4 py-3">Invoice</th>
                    <th class="px-4 py-3">Business</th>
                    <th class="px-4 py-3">Plan</th>
                    <th class="px-4 py-3 text-right">Amount</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Method</th>
                    <th class="px-4 py-3">Paid at</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($payments as $payment)
                    <tr>
                        <td class="px-4 py-3 font-medium text-slate-900">{{ $payment->invoice_number }}</td>
                        <td class="px-4 py-3">
                            <p class="text-slate-800">{{ $payment->business?->name ?? '—' }}</p>
                            <p class="text-xs text-slate-500">{{ $payment->business?->email }}</p>
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ $payment->plan?->name ?? '—' }}</td>
                        <td class="px-4 py-3 text-right text-slate-800">{{ $payment->currency }} {{ number_format((float) $payment->amount, 2) }}</td>
                        <td class="px-4 py-3">
                            @php
                                $badge = match ($payment->status) {
                                    'paid' => 'bg-emerald-50 text-emerald-700',
                                    'pending' => 'bg-amber-50 text-amber-700',
                                    'refunded' => 'bg-purple-50 text-purple-700',
                                    'failed' => 'bg-red-50 text-red-700',
                                    default => 'bg-slate-100 text-slate-600',
                                };
                            @endphp
                            <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $badge }}">{{ ucfirst($payment->status) }}</span>
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ $payment->method ? ucfirst(str_replace('_', ' ', $payment->method)) : '—' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $payment->paid_at?->format('d M Y') ?? '—' }}</td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap justify-end gap-2">
                                @if ($payment->status === 'pending')
                                    <form method="POST" action="{{ route('admin.payments.status', $payment) }}"
                                          data-confirm="Mark invoice {{ $payment->invoice_number }} as paid? This records the payment as received.">
                                        @csrf
                                        <input type="hidden" name="status" value="paid">
                                        <button type="submit" class="rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-emerald-700">Mark paid</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.payments.status', $payment) }}"
                                          data-confirm="Mark invoice {{ $payment->invoice_number }} as failed?">
                                        @csrf
                                        <input type="hidden" name="status" value="failed">
                                        <button type="submit" class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Mark failed</button>
                                    </form>
                                @elseif ($payment->status === 'paid')
                                    <form method="POST" action="{{ route('admin.payments.status', $payment) }}"
                                          data-confirm="Refund invoice {{ $payment->invoice_number }}? The payment will be marked as refunded.">
                                        @csrf
                                        <input type="hidden" name="status" value="refunded">
                                        <button type="submit" class="rounded-lg border border-purple-300 px-2.5 py-1 text-xs font-medium text-purple-700 hover:bg-purple-50">Refund</button>
                                    </form>
                                @else
                                    <span class="text-xs text-slate-400">No actions</span>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-10 text-center text-slate-500">No payments match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $payments->links() }}</div>
@endsection
