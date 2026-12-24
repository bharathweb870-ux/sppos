@extends('layouts.app')
@section('title', 'Expenses - '.$business->name)
@section('content')
<div class="mb-6 flex items-center justify-between">
    <h1 class="text-2xl font-semibold text-slate-900">Expenses</h1>
    @if ($tenantContext->hasPermission('finance.create'))
        <a href="{{ route('expenses.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">New expense</a>
    @endif
</div>
<form method="GET" class="mb-4 flex gap-2">
    <input name="q" value="{{ $filters['q'] }}" placeholder="Search" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
    <select name="category" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
        <option value="all" @selected($filters['category']==='all')>All categories</option>
        @foreach ($categories as $cat)<option value="{{ $cat }}" @selected($filters['category']===$cat)>{{ $cat }}</option>@endforeach
    </select>
    <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm">Filter</button>
</form>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
<table class="min-w-full divide-y divide-slate-200 text-sm">
<thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-4 py-3 text-left">Date</th><th class="px-4 py-3 text-left">Category</th><th class="px-4 py-3 text-left">Description</th><th class="px-4 py-3 text-left">Branch</th><th class="px-4 py-3 text-right">Amount</th><th class="px-4 py-3"></th></tr></thead>
<tbody class="divide-y divide-slate-100">
@foreach ($expenses as $e)
<tr><td class="px-4 py-3">{{ $e->expense_date?->format('Y-m-d') }}</td><td class="px-4 py-3">{{ $e->category }}</td><td class="px-4 py-3">{{ $e->description }}</td><td class="px-4 py-3">{{ $e->branch?->name }}</td><td class="px-4 py-3 text-right">{{ number_format((float)$e->amount,2) }}</td><td class="px-4 py-3 text-right">@if($tenantContext->hasPermission('finance.edit'))<a href="{{ route('expenses.edit', $e) }}" class="text-slate-600 hover:underline">Edit</a>@endif @if($tenantContext->hasPermission('finance.create'))<form method="POST" action="{{ route('expenses.destroy', $e) }}" class="inline">@csrf @method('DELETE')<button class="ml-2 text-red-600 hover:underline">Delete</button></form>@endif</td></tr>
@endforeach
</tbody></table></div>
<div class="mt-4">{{ $expenses->links() }}</div>
@endsection