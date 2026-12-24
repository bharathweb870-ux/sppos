@extends($layout ?? 'layouts.app')
@section('title', $customer->name.' - '.$business->name)
@section('content')
<div class="mb-4"><a href="{{ route('customers.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Customers</a></div>
<h1 class="text-2xl font-semibold text-slate-900">{{ $customer->name }}</h1>
<p class="mt-1 text-sm text-slate-500">{{ $customer->mobile }} &middot; {{ $customer->email }} &middot; {{ $customer->address }}</p>
<div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 max-w-xl">
<div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs text-slate-500">Outstanding balance</p><p class="text-xl font-semibold">{{ number_format((float)$customer->outstanding_balance,2) }}</p></div>
<div class="rounded-2xl border border-slate-200 bg-white p-4"><p class="text-xs text-slate-500">Credit limit</p><p class="text-xl font-semibold">{{ number_format((float)$customer->credit_limit,2) }}</p></div>
</div>
<div class="mt-6 flex gap-2">
@if ($tenantContext->hasPermission('customers.edit'))
<a href="{{ route('customers.edit', $customer) }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Edit</a>
@endif
@if ($tenantContext->hasPermission('finance.create'))
<a href="{{ route('customer-payments.create', ['customer_id' => $customer->id]) }}" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white">Record payment</a>
@endif
</div>
<h2 class="mt-8 text-lg font-semibold text-slate-900">Payment history</h2>
<div class="mt-3 overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
<table class="min-w-full divide-y divide-slate-200 text-sm">
<thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-4 py-3 text-left">Date</th><th class="px-4 py-3 text-right">Amount</th><th class="px-4 py-3 text-left">Method</th><th class="px-4 py-3 text-left">Reference</th></tr></thead>
<tbody class="divide-y divide-slate-100">
@foreach ($customer->payments as $p)
<tr><td class="px-4 py-3">{{ $p->paid_at?->format('Y-m-d H:i') }}</td><td class="px-4 py-3 text-right">{{ number_format((float)$p->amount,2) }}</td><td class="px-4 py-3">{{ $p->method }}</td><td class="px-4 py-3">{{ $p->reference }}</td></tr>
@endforeach
</tbody></table></div>
@endsection