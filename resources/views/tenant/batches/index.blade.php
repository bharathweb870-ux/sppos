@extends('layouts.app')
@section('title', 'Batches - '.$business->name)
@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="text-2xl font-semibold text-slate-900">Product batches &amp; expiry</h1>
        <p class="mt-1 text-sm text-slate-500">Track batch numbers, manufacturing and expiry dates, suppliers and remaining quantities.</p>
    </div>
    @if ($tenantContext->hasPermission('grocery.manage'))
        <a href="{{ route('batches.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">Register batch</a>
    @endif
</div>

@if ($expiredCount > 0 || $nearCount > 0)
    <div class="mb-4 flex flex-wrap gap-3">
        @if ($expiredCount > 0)
            <a href="{{ route('batches.index', ['status' => 'expired']) }}" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"><span class="font-semibold">Expired:</span> {{ $expiredCount }} batch(es) with stock remaining</a>
        @endif
        @if ($nearCount > 0)
            <a href="{{ route('batches.index', ['status' => 'near_expiry']) }}" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"><span class="font-semibold">Near expiry:</span> {{ $nearCount }} batch(es) expiring within 30 days</a>
        @endif
    </div>
@endif

<form method="GET" action="{{ route('batches.index') }}" class="mb-4 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-4">
    <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Search batch, product or SKU" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
    <select name="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
        <option value="all" @selected($filters['status'] === 'all')>All expiry states</option>
        <option value="expired" @selected($filters['status'] === 'expired')>Expired</option>
        <option value="near_expiry" @selected($filters['status'] === 'near_expiry')>Near expiry (30 days)</option>
        <option value="ok" @selected($filters['status'] === 'ok')>OK</option>
    </select>
    <select name="branch_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
        <option value="">All branches</option>
        @foreach ($branches as $branch)
            <option value="{{ $branch->id }}" @selected((string) $filters['branch_id'] === (string) $branch->id)>{{ $branch->name }}</option>
        @endforeach
    </select>
    <div class="flex gap-2">
        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Filter</button>
        <a href="{{ route('batches.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Reset</a>
    </div>
</form>

<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
<table class="min-w-full divide-y divide-slate-200 text-sm">
<thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-4 py-3 text-left">Product</th><th class="px-4 py-3 text-left">Branch</th><th class="px-4 py-3 text-left">Batch</th><th class="px-4 py-3 text-left">Manufactured</th><th class="px-4 py-3 text-left">Expiry</th><th class="px-4 py-3 text-right">Qty remaining</th><th class="px-4 py-3 text-right">Cost</th><th class="px-4 py-3 text-left">Supplier</th><th class="px-4 py-3"></th></tr></thead>
<tbody class="divide-y divide-slate-100">
@forelse ($batches as $b)
<tr>
    <td class="px-4 py-3">{{ $b->product?->name }}</td>
    <td class="px-4 py-3">{{ $b->branch?->name }}</td>
    <td class="px-4 py-3">{{ $b->batch_number ?: '-' }}<div class="text-xs text-slate-400">{{ $b->purchase_reference }}</div></td>
    <td class="px-4 py-3">{{ $b->manufacturing_date?->format('Y-m-d') ?? '-' }}</td>
    <td class="px-4 py-3">
        {{ $b->expiry_date?->format('Y-m-d') ?? '-' }}
        @if ($b->expiry_date && $b->expiry_date->isPast())
            <span class="ml-1 rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700">Expired</span>
        @elseif ($b->expiry_date && $b->expiry_date->lte(now()->addDays(30)))
            <span class="ml-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700">Near expiry</span>
        @endif
    </td>
    <td class="px-4 py-3 text-right">{{ rtrim(rtrim(number_format((float)$b->quantity,3),'0'),'.') }}</td>
    <td class="px-4 py-3 text-right">{{ number_format((float)$b->cost_price,2) }}</td>
    <td class="px-4 py-3">{{ $b->supplier?->name ?? '-' }}</td>
    <td class="px-4 py-3 text-right">@if($tenantContext->hasPermission('grocery.manage'))<form method="POST" action="{{ route('batches.destroy',$b) }}" class="inline" data-confirm="Delete this batch?">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Delete</button></form>@endif</td>
</tr>
@empty
<tr><td colspan="9" class="px-4 py-8 text-center text-slate-500">No batches found.</td></tr>
@endforelse
</tbody></table></div>
<div class="mt-4">{{ $batches->links() }}</div>
@endsection
