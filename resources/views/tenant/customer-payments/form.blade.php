@extends('layouts.app')
@section('title', 'Record customer payment - '.$business->name)
@section('content')
<h1 class="mb-4 text-2xl font-semibold text-slate-900">Record customer payment</h1>
<form method="POST" action="{{ route('customer-payments.store') }}" class="max-w-2xl space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
@csrf
<div><label class="block text-sm font-medium text-slate-700">Customer</label><select name="customer_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">@foreach ($customers as $c)<option value="{{ $c->id }}" @selected(old('customer_id', $customer->id ?? '')==$c->id)>{{ $c->name }} ({{ number_format((float)$c->outstanding_balance,2) }})</option>@endforeach</select></div>
<div><label class="block text-sm font-medium text-slate-700">Branch</label><select name="branch_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id', $branches->first()->id ?? '')==$b->id)>{{ $b->name }}</option>@endforeach</select></div>
<div><label class="block text-sm font-medium text-slate-700">Amount</label><input name="amount" type="number" step="0.01" value="{{ old('amount') }}" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Method</label><select name="method" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">@foreach (['cash','card','bank','mobile'] as $m)<option value="{{ $m }}">{{ $m }}</option>@endforeach</select></div>
<div><label class="block text-sm font-medium text-slate-700">Reference</label><input name="reference" value="{{ old('reference') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Note</label><input name="note" value="{{ old('note') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div class="flex gap-2"><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">Save</button><a href="{{ route('customer-payments.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Cancel</a></div>
</form>
@endsection