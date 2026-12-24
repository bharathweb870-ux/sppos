@extends('layouts.app')
@section('title', 'Serials - '.$business->name)
@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="text-2xl font-semibold text-slate-900">Serial / IMEI numbers</h1>
        <p class="mt-1 text-sm text-slate-500">Unique serial and IMEI tracking with warranty dates and status lifecycle.</p>
    </div>
    @if ($tenantContext->hasPermission('mobile_shop.manage'))
        <a href="{{ route('serials.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">Register serial</a>
    @endif
</div>
<form method="GET" class="mb-4 grid gap-2 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-4">
    <input type="search" name="q" value="{{ $search }}" placeholder="Search serial, IMEI, product or SKU" class="rounded-lg border border-slate-300 px-3 py-2 text-sm sm:col-span-2">
    <select name="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
        <option value="all" @selected($status === 'all')>All statuses</option>
        @foreach ($statuses as $value => $label)
            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <div class="flex gap-2">
        <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Search</button>
        <a href="{{ route('serials.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Reset</a>
    </div>
</form>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
<table class="min-w-full divide-y divide-slate-200 text-sm">
<thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-4 py-3 text-left">Serial</th><th class="px-4 py-3 text-left">IMEI</th><th class="px-4 py-3 text-left">Product</th><th class="px-4 py-3 text-left">Branch</th><th class="px-4 py-3 text-left">Warranty</th><th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3"></th></tr></thead>
<tbody class="divide-y divide-slate-100">
@forelse ($serials as $s)
<tr>
    <td class="px-4 py-3 font-mono text-sm">{{ $s->serial_number }}</td>
    <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ $s->imei ?: '-' }}</td>
    <td class="px-4 py-3">{{ $s->product?->name }}@if ($s->variant)<div class="text-xs text-slate-500">{{ $s->variant->displayName() }}</div>@endif</td>
    <td class="px-4 py-3">{{ $s->branch?->name }}</td>
    <td class="px-4 py-3 text-xs text-slate-600">{{ $s->warranty_start?->format('Y-m-d') ?? '-' }} &rarr; {{ $s->warranty_end?->format('Y-m-d') ?? '-' }}</td>
    <td class="px-4 py-3">
        <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $s->status === 'sold' ? 'bg-slate-100 text-slate-600' : ($s->status === 'in_stock' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700') }}">{{ $statuses[$s->status] ?? $s->status }}</span>
    </td>
    <td class="px-4 py-3 text-right">
        @if ($tenantContext->hasPermission('mobile_shop.manage') && $s->status !== 'sold')
            <form method="POST" action="{{ route('serials.status', $s) }}" class="mb-1 inline-flex items-center gap-1">
                @csrf @method('PUT')
                <select name="status" class="rounded border border-slate-300 px-1.5 py-1 text-xs">
                    @foreach ($statuses as $value => $label)
                        @if ($value !== 'sold')
                            <option value="{{ $value }}" @selected($s->status === $value)>{{ $label }}</option>
                        @endif
                    @endforeach
                </select>
                <button class="rounded bg-slate-100 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-200">Set</button>
            </form>
            <form method="POST" action="{{ route('serials.destroy', $s) }}" class="inline" data-confirm="Delete serial {{ $s->serial_number }}?">@csrf @method('DELETE')<button class="text-red-600 hover:underline">Delete</button></form>
        @endif
    </td>
</tr>
@empty
<tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No serials found.</td></tr>
@endforelse
</tbody></table></div>
<div class="mt-4">{{ $serials->links() }}</div>
@endsection
