@extends('layouts.app')
@section('title', 'Financial reports - '.$business->name)
@section('content')
<h1 class="mb-4 text-2xl font-semibold text-slate-900">Financial reports</h1>
<form method="GET" class="mb-4 flex gap-2">
    <input type="date" name="from" value="{{ $from }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
    <input type="date" name="to" value="{{ $to }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
    <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm">Run</button>
</form>
<div class="grid gap-4 md:grid-cols-3 max-w-3xl">
<div class="rounded-2xl border border-slate-200 bg-white p-5"><p class="text-xs text-slate-500">Sales total</p><p class="text-xl font-semibold">{{ number_format($salesTotal,2) }}</p></div>
<div class="rounded-2xl border border-slate-200 bg-white p-5"><p class="text-xs text-slate-500">Expenses total</p><p class="text-xl font-semibold">{{ number_format($expensesTotal,2) }}</p></div>
<div class="rounded-2xl border border-slate-200 bg-white p-5"><p class="text-xs text-slate-500">Profit (sales - expenses)</p><p class="text-xl font-semibold">{{ number_format($profit,2) }}</p></div>
<div class="rounded-2xl border border-slate-200 bg-white p-5"><p class="text-xs text-slate-500">Customer payments received</p><p class="text-xl font-semibold">{{ number_format($customerPaymentsTotal,2) }}</p></div>
<div class="rounded-2xl border border-slate-200 bg-white p-5"><p class="text-xs text-slate-500">Supplier payments made</p><p class="text-xl font-semibold">{{ number_format($supplierPaymentsTotal,2) }}</p></div>
<div class="rounded-2xl border border-slate-200 bg-white p-5"><p class="text-xs text-slate-500">Outstanding customer balance</p><p class="text-xl font-semibold">{{ number_format($outstandingCustomers,2) }}</p></div>
</div>
@endsection