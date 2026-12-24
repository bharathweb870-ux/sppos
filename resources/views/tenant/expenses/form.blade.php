@extends('layouts.app')
@section('title', ($expense ? 'Edit expense' : 'New expense').' - '.$business->name)
@section('content')
<h1 class="mb-4 text-2xl font-semibold text-slate-900">{{ $expense ? 'Edit expense' : 'New expense' }}</h1>
<form method="POST" action="{{ $expense ? route('expenses.update', $expense) : route('expenses.store') }}" class="max-w-2xl space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
@csrf
@if ($expense) @method('PUT') @endif
<div><label class="block text-sm font-medium text-slate-700">Branch</label><select name="branch_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id', $expense->branch_id ?? '')==$b->id)>{{ $b->name }}</option>@endforeach</select></div>
<div><label class="block text-sm font-medium text-slate-700">Category</label><select name="category" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">--</option>@foreach ($categories as $cat)<option value="{{ $cat }}" @selected(old('category', $expense->category ?? '')===$cat)>{{ $cat }}</option>@endforeach</select></div>
<div><label class="block text-sm font-medium text-slate-700">Description</label><input name="description" value="{{ old('description', $expense->description ?? '') }}" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Amount</label><input name="amount" type="number" step="0.01" value="{{ old('amount', $expense->amount ?? '') }}" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Date</label><input name="expense_date" type="date" value="{{ old('expense_date', $expense ? $expense->expense_date->format('Y-m-d') : now()->toDateString()) }}" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Payment method</label><select name="payment_method" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">@foreach (['cash','card','bank','mobile'] as $m)<option value="{{ $m }}" @selected(old('payment_method', $expense->payment_method ?? 'cash')===$m)>{{ $m }}</option>@endforeach</select></div>
<div><label class="block text-sm font-medium text-slate-700">Reference</label><input name="reference" value="{{ old('reference', $expense->reference ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div class="flex gap-2"><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">Save</button><a href="{{ route('expenses.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Cancel</a></div>
</form>
@endsection