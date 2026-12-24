@extends('layouts.app')
@section('title', 'Product attributes - '.$business->name)
@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <a href="{{ route('products.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Products</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">Product attributes</h1>
        <p class="mt-1 text-sm text-slate-500">Reusable attributes such as Size, Colour, Material or Storage capacity.</p>
    </div>
    @if ($tenantContext->hasPermission('attributes.manage'))
        <a href="{{ route('attributes.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add attribute</a>
    @endif
</div>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <tr><th class="px-4 py-3">Attribute</th><th class="px-4 py-3">Type</th><th class="px-4 py-3">Options</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($attributes as $attribute)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $attribute->name }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $attribute->input_type }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $attribute->options ? implode(', ', $attribute->options) : '-' }}</td>
                    <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $attribute->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $attribute->is_active ? 'Active' : 'Inactive' }}</span></td>
                    <td class="px-4 py-3 text-right">@if ($tenantContext->hasPermission('attributes.manage'))<a href="{{ route('attributes.edit', $attribute) }}" class="text-sm font-medium text-slate-700 hover:underline">Edit</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">No custom attributes yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@if ($shared->isNotEmpty())
    <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="text-base font-semibold text-slate-900">Shared attributes (available to all businesses)</h2>
        <p class="mt-2 text-sm text-slate-600">{{ $shared->pluck('name')->implode(', ') }}</p>
    </section>
@endif
@endsection
