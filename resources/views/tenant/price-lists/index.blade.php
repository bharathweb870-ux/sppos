@extends('layouts.app')
@section('title', 'Price lists - '.$business->name)
@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <a href="{{ route('products.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Products</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">Price lists &amp; quantity pricing</h1>
        <p class="mt-1 text-sm text-slate-500">Set wholesale, customer-specific and quantity tier prices used at POS checkout.</p>
    </div>
    @if ($tenantContext->hasPermission('price_lists.manage'))
        <a href="{{ route('price-lists.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add price list</a>
    @endif
</div>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <tr><th class="px-4 py-3">Price list</th><th class="px-4 py-3">Tiers</th><th class="px-4 py-3">Effective</th><th class="px-4 py-3">Default</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($lists as $list)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $list->name }}<div class="text-xs text-slate-500">{{ $list->description }}</div></td>
                    <td class="px-4 py-3 text-slate-600">{{ $list->items_count }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $list->effective_from?->format('Y-m-d') ?? 'Any' }} – {{ $list->effective_to?->format('Y-m-d') ?? 'Open' }}</td>
                    <td class="px-4 py-3">{{ $list->is_default ? 'Yes' : '-' }}</td>
                    <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $list->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $list->is_active ? 'Active' : 'Inactive' }}</span></td>
                    <td class="px-4 py-3 text-right">@if ($tenantContext->hasPermission('price_lists.manage'))<a href="{{ route('price-lists.edit', $list) }}" class="text-sm font-medium text-slate-700 hover:underline">Edit</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No price lists yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
