@extends('layouts.app')
@section('title', ($recipe ? 'Edit recipe' : 'Add recipe').' - '.$business->name)
@section('content')
<div class="mb-6">
    <a href="{{ route('recipes.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All recipes</a>
    <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $recipe ? 'Edit recipe' : 'Add recipe' }}</h1>
</div>
<form method="POST" action="{{ $recipe ? route('recipes.update', $recipe) : route('recipes.store') }}" class="space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    @csrf
    @if ($recipe) @method('PUT') @endif
    <div class="grid gap-4 sm:grid-cols-3">
        <div>
            <label class="block text-sm font-medium text-slate-700">Sellable product</label>
            <select name="product_id" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">Select product</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}" @selected((int) old('product_id', $recipe?->product_id ?? $selectedProductId ?? 0) === $product->id)>{{ $product->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Recipe name (optional)</label>
            <input name="name" type="text" value="{{ old('name', $recipe?->name) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Deduct timing</label>
            <select name="deduct_timing" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="at_sale" @selected(old('deduct_timing', $recipe?->deduct_timing ?? 'at_sale') === 'at_sale')>At sale</option>
                <option value="on_kitchen_complete" @selected(old('deduct_timing', $recipe?->deduct_timing) === 'on_kitchen_complete')>On kitchen complete</option>
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Yield quantity</label>
            <input name="yield_quantity" type="number" step="0.001" min="0.001" value="{{ old('yield_quantity', $recipe?->yield_quantity ?? 1) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Yield unit</label>
            <select name="yield_unit_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">Product unit</option>
                @foreach ($units as $unit)
                    <option value="{{ $unit->id }}" @selected((int) old('yield_unit_id', $recipe?->yield_unit_id) === $unit->id)>{{ $unit->name }} ({{ $unit->abbreviation }})</option>
                @endforeach
            </select>
        </div>
        <label class="flex items-end gap-2 text-sm text-slate-700">
            <input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $recipe?->is_active ?? true)) class="rounded border-slate-300"> Recipe is active
        </label>
        <div class="sm:col-span-3">
            <label class="block text-sm font-medium text-slate-700">Notes</label>
            <input name="notes" type="text" value="{{ old('notes', $recipe?->notes) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
    </div>

    <div>
        <h2 class="text-sm font-semibold text-slate-900">Ingredients</h2>
        <p class="mt-1 text-xs text-slate-500">Example: Chicken 150 g, Godamba roti 2 pcs, Vegetables 100 g, Egg 1 pc.</p>
        <div class="mt-3 space-y-2">
            @php($existing = old('items', $recipe ? $items->map(fn ($i) => ['ingredient_product_id' => $i->ingredient_product_id, 'quantity' => $i->quantity, 'unit_id' => $i->unit_id, 'notes' => $i->notes])->all() : []))
            @for ($i = 0; $i < max(5, count($existing) + 2); $i++)
                @php($row = $existing[$i] ?? [])
                <div class="grid gap-2 sm:grid-cols-4">
                    <select name="items[{{ $i }}][ingredient_product_id]" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Select ingredient</option>
                        @foreach ($products as $ingredient)
                            <option value="{{ $ingredient->id }}" @selected((int) ($row['ingredient_product_id'] ?? 0) === $ingredient->id)>{{ $ingredient->name }} ({{ $ingredient->sku }})</option>
                        @endforeach
                    </select>
                    <input name="items[{{ $i }}][quantity]" type="number" step="0.001" min="0.001" value="{{ $row['quantity'] ?? '' }}" placeholder="Quantity" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <select name="items[{{ $i }}][unit_id]" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Ingredient base unit</option>
                        @foreach ($units as $unit)
                            <option value="{{ $unit->id }}" @selected((int) ($row['unit_id'] ?? 0) === $unit->id)>{{ $unit->name }} ({{ $unit->abbreviation }})</option>
                        @endforeach
                    </select>
                    <input name="items[{{ $i }}][notes]" type="text" value="{{ $row['notes'] ?? '' }}" placeholder="Note" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </div>
            @endfor
        </div>
    </div>

    <div class="flex gap-2">
        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">{{ $recipe ? 'Save recipe' : 'Create recipe' }}</button>
        <a href="{{ route('recipes.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Cancel</a>
    </div>
</form>
@if ($recipe)
    <form method="POST" action="{{ route('recipes.destroy', $recipe) }}" class="mt-6" data-confirm="Delete this recipe?">
        @csrf @method('DELETE')
        <button class="rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50">Delete recipe</button>
    </form>
@endif
@endsection
