@extends('layouts.app')
@section('title', ($priceList ? 'Edit price list' : 'Add price list').' - '.$business->name)
@section('content')
<div class="mb-6">
    <a href="{{ route('price-lists.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All price lists</a>
    <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $priceList ? 'Edit price list: '.$priceList->name : 'Add price list' }}</h1>
</div>
<form method="POST" action="{{ $priceList ? route('price-lists.update', $priceList) : route('price-lists.store') }}" class="space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    @csrf
    @if ($priceList) @method('PUT') @endif
    <div class="grid gap-4 sm:grid-cols-3">
        <div>
            <label class="block text-sm font-medium text-slate-700">Name</label>
            <input name="name" type="text" required value="{{ old('name', $priceList?->name) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Effective from</label>
            <input name="effective_from" type="date" value="{{ old('effective_from', $priceList?->effective_from?->format('Y-m-d')) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Effective to</label>
            <input name="effective_to" type="date" value="{{ old('effective_to', $priceList?->effective_to?->format('Y-m-d')) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div class="sm:col-span-3">
            <label class="block text-sm font-medium text-slate-700">Description</label>
            <input name="description" type="text" value="{{ old('description', $priceList?->description) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <label class="flex items-center gap-2 text-sm text-slate-700"><input type="hidden" name="is_default" value="0"><input type="checkbox" name="is_default" value="1" @checked(old('is_default', $priceList?->is_default ?? false)) class="rounded border-slate-300"> Default price list</label>
        <label class="flex items-center gap-2 text-sm text-slate-700"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $priceList?->is_active ?? true)) class="rounded border-slate-300"> Active</label>
    </div>

    <div>
        <h2 class="text-sm font-semibold text-slate-900">Quantity tiers</h2>
        <p class="mt-1 text-xs text-slate-500">Example: 1–9 = 500, 10–49 = 450, 50+ = 400. Leave max quantity blank for "and above".</p>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                    <tr><th class="px-2 py-2">Product</th><th class="px-2 py-2">Variant</th><th class="px-2 py-2">Min qty</th><th class="px-2 py-2">Max qty</th><th class="px-2 py-2">Price</th></tr>
                </thead>
                <tbody>
                    @for ($i = 0; $i < max(5, $items->count() + 2); $i++)
                        @php($item = $items->values()->get($i))
                        <tr>
                            <td class="px-1 py-1">
                                <select name="items[{{ $i }}][product_id]" class="w-full rounded border border-slate-300 px-2 py-1.5 text-sm">
                                    <option value="">—</option>
                                    @foreach ($products as $product)
                                        <option value="{{ $product->id }}" @selected((int) old("items.$i.product_id", $item?->product_id) === $product->id)>{{ $product->name }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="px-1 py-1">
                                <select name="items[{{ $i }}][variant_id]" class="w-full rounded border border-slate-300 px-2 py-1.5 text-sm">
                                    <option value="">—</option>
                                    @foreach ($variants as $variant)
                                        <option value="{{ $variant->id }}" @selected((int) old("items.$i.variant_id", $item?->variant_id) === $variant->id)>{{ $variant->product?->name }} — {{ $variant->displayName() }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="px-1 py-1"><input name="items[{{ $i }}][min_quantity]" type="number" step="0.001" min="0" value="{{ old("items.$i.min_quantity", $item?->min_quantity ?? '') }}" class="w-24 rounded border border-slate-300 px-2 py-1.5 text-sm"></td>
                            <td class="px-1 py-1"><input name="items[{{ $i }}][max_quantity]" type="number" step="0.001" min="0" value="{{ old("items.$i.max_quantity", $item?->max_quantity ?? '') }}" class="w-24 rounded border border-slate-300 px-2 py-1.5 text-sm"></td>
                            <td class="px-1 py-1"><input name="items[{{ $i }}][price]" type="number" step="0.01" min="0" value="{{ old("items.$i.price", $item?->price ?? '') }}" class="w-28 rounded border border-slate-300 px-2 py-1.5 text-sm"></td>
                        </tr>
                    @endfor
                </tbody>
            </table>
        </div>
    </div>

    <div class="flex gap-2">
        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">{{ $priceList ? 'Save price list' : 'Create price list' }}</button>
        <a href="{{ route('price-lists.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Cancel</a>
    </div>
</form>
@if ($priceList)
    <form method="POST" action="{{ route('price-lists.destroy', $priceList) }}" class="mt-6" data-confirm="Delete price list {{ $priceList->name }}?">
        @csrf @method('DELETE')
        <button class="rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50">Delete price list</button>
    </form>
@endif
@endsection
