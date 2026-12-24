@extends('layouts.app')
@section('title', 'Recipes - '.$business->name)
@section('content')
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <a href="{{ route('products.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Products</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">Recipes &amp; ingredients</h1>
        <p class="mt-1 text-sm text-slate-500">Ingredients consumed when a restaurant or bakery product is sold, with recipe costing.</p>
    </div>
    @if ($tenantContext->hasPermission('recipes.manage'))
        <a href="{{ route('recipes.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add recipe</a>
    @endif
</div>
<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <tr><th class="px-4 py-3">Product</th><th class="px-4 py-3">Yield</th><th class="px-4 py-3">Ingredients</th><th class="px-4 py-3 text-right">Recipe cost</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($recipes as $recipe)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $recipe->product?->name }}<div class="text-xs text-slate-500">{{ $recipe->name }}</div></td>
                    <td class="px-4 py-3 text-slate-600">{{ rtrim(rtrim(number_format((float) $recipe->yield_quantity, 3), '0'), '.') }} {{ $recipe->yieldUnit?->abbreviation ?? $recipe->product?->unit }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $recipe->items->count() }}</td>
                    <td class="px-4 py-3 text-right text-slate-700">{{ number_format((float) ($costs[$recipe->id] ?? 0), 2) }}</td>
                    <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $recipe->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $recipe->is_active ? 'Active' : 'Inactive' }}</span></td>
                    <td class="px-4 py-3 text-right">@if ($tenantContext->hasPermission('recipes.manage'))<a href="{{ route('recipes.edit', $recipe) }}" class="text-sm font-medium text-slate-700 hover:underline">Edit</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No recipes yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
