@extends($layout ?? 'layouts.pos')
@section('title', 'Customers - '.$business->name)
@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-semibold text-slate-900">Customers</h1>
    @if ($tenantContext->hasPermission('customers.create'))
        <a href="{{ route('customers.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">New customer</a>
    @endif
</div>
<form method="GET" class="mb-4 flex flex-col gap-2 sm:flex-row">
    <input name="q" value="{{ $filters['q'] }}" placeholder="Search customers" class="min-w-0 w-full flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm">
    <select name="status" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm sm:w-auto">
        <option value="all" @selected($filters['status']==='all')>All</option>
        <option value="active" @selected($filters['status']==='active')>Active</option>
        <option value="inactive" @selected($filters['status']==='inactive')>Inactive</option>
    </select>
    <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm">Filter</button>
</form>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
<table class="min-w-full divide-y divide-slate-200 text-sm">
<thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr>
<th class="px-4 py-3 text-left">Name</th><th class="px-4 py-3 text-left">Mobile</th><th class="px-4 py-3 text-left">Email</th><th class="px-4 py-3 text-right">Outstanding</th><th class="px-4 py-3 text-right">Credit limit</th><th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3"></th>
</tr></thead><tbody class="divide-y divide-slate-100">
@foreach ($customers as $c)
<tr>
<td class="px-4 py-3 font-medium text-slate-900"><a href="{{ route('customers.show', $c) }}" class="hover:underline">{{ $c->name }}</a></td>
<td class="px-4 py-3 text-slate-600">{{ $c->mobile }}</td>
<td class="px-4 py-3 text-slate-600">{{ $c->email }}</td>
<td class="px-4 py-3 text-right">{{ number_format((float)$c->outstanding_balance,2) }}</td>
<td class="px-4 py-3 text-right">{{ number_format((float)$c->credit_limit,2) }}</td>
<td class="px-4 py-3">{{ $c->is_active ? 'Active' : 'Inactive' }}</td>
<td class="px-4 py-3 text-right"><a href="{{ route('customers.edit', $c) }}" class="text-slate-600 hover:underline">Edit</a></td>
</tr>
@endforeach
</tbody></table></div>
<div class="mt-4">{{ $customers->links() }}</div>
@endsection