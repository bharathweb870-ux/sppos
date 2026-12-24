@extends('layouts.app')
@section('title', 'Financial ledger - '.$business->name)
@section('content')
<h1 class="mb-4 text-2xl font-semibold text-slate-900">Financial ledger</h1>
<div class="grid gap-6 md:grid-cols-2">
<div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
<h2 class="font-semibold text-slate-900">Recent sales</h2>
<ul class="mt-2 divide-y divide-slate-100 text-sm">
@foreach ($recentSales as $s)<li class="py-1 flex justify-between"><span>{{ $s->invoice_number ?? ('Sale #'.$s->id) }} &middot; {{ $s->sold_at?->format('Y-m-d') }}</span><span>{{ number_format((float)$s->total,2) }}</span></li>@endforeach
</ul></div>
<div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
<h2 class="font-semibold text-slate-900">Recent expenses</h2>
<ul class="mt-2 divide-y divide-slate-100 text-sm">
@foreach ($expenses as $e)<li class="py-1 flex justify-between"><span>{{ $e->description }} &middot; {{ $e->expense_date?->format('Y-m-d') }}</span><span>{{ number_format((float)$e->amount,2) }}</span></li>@endforeach
</ul></div>
<div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
<h2 class="font-semibold text-slate-900">Customer payments</h2>
<ul class="mt-2 divide-y divide-slate-100 text-sm">
@foreach ($customerPayments as $p)<li class="py-1 flex justify-between"><span>{{ $p->customer?->name }} &middot; {{ $p->paid_at?->format('Y-m-d') }}</span><span>{{ number_format((float)$p->amount,2) }}</span></li>@endforeach
</ul></div>
<div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
<h2 class="font-semibold text-slate-900">Supplier payments</h2>
<ul class="mt-2 divide-y divide-slate-100 text-sm">
@foreach ($supplierPayments as $p)<li class="py-1 flex justify-between"><span>{{ $p->supplier?->name }} &middot; {{ $p->paid_at?->format('Y-m-d') }}</span><span>{{ number_format((float)$p->amount,2) }}</span></li>@endforeach
</ul></div>
</div>
@endsection