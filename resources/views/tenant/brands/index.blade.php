@extends('layouts.app')
@section('title', 'Brands - '.$business->name)
@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <a href="{{ route('products.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Products</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">Brands</h1>
    </div>
    @if ($tenantContext->hasPermission('brands.create'))
        <a href="{{ route('brands.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add brand</a>
    @endif
</div>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <tr><th class="px-4 py-3">Brand</th><th class="px-4 py-3">Products</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($brands as $brand)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $brand->name }}<div class="text-xs text-slate-500">{{ $brand->description }}</div></td>
                    <td class="px-4 py-3 text-slate-600">{{ $brand->products_count }}</td>
                    <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $brand->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $brand->is_active ? 'Active' : 'Inactive' }}</span></td>
                    <td class="px-4 py-3 text-right">
                        @if ($tenantContext->hasPermission('brands.edit'))
                            <a href="{{ route('brands.edit', $brand) }}" class="text-sm font-medium text-slate-700 hover:underline">Edit</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="px-4 py-8 text-center text-slate-500">No brands yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $brands->links() }}</div>
@endsection
