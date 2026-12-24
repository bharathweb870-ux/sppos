@extends('layouts.app')
@section('title', 'Supplier payments - '.$business->name)
@section('content')
<div class="mb-6 flex items-center justify-between">
    <h1 class="text-2xl font-semibold text-slate-900">Supplier payments</h1>
    @if ($tenantContext->hasPermission('finance.create'))
        <a href="{{ route('supplier-payments.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">Record payment</a>
    @endif
</div>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
<table class="min-w-full divide-y divide-slate-200 text-sm">
<thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-4 py-3 text-left">Date</th><th class="px-4 py-3 text-left">Supplier</th><th class="px-4 py-3 text-left">PO</th><th class="px-4 py-3 text-right">Amount</th><th class="px-4 py-3 text-left">Method</th><th class="px-4 py-3 text-left">Reference</th></tr></thead>
<tbody class="divide-y divide-slate-100">
@foreach ($payments as $p)
<tr><td class="px-4 py-3">{{ $p->paid_at?->format('Y-m-d H:i') }}</td><td class="px-4 py-3">{{ $p->supplier?->name }}</td><td class="px-4 py-3">{{ $p->purchaseOrder?->po_number }}</td><td class="px-4 py-3 text-right">{{ number_format((float)$p->amount,2) }}</td><td class="px-4 py-3">{{ $p->method }}</td><td class="px-4 py-3">{{ $p->reference }}</td></tr>
@endforeach
</tbody></table></div>
<div class="mt-4">{{ $payments->links() }}</div>
@endsection