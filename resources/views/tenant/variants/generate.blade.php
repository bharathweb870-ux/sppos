@extends('layouts.app')

@section('title', 'Generate variants - '.$business->name)

@section('content')
<div class="mb-4 flex items-center justify-between">
    <h1 class="text-2xl font-semibold text-slate-900">Generate variants</h1>
    <a href="{{ route('variants.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Back</a>
</div>

<form method="POST" action="{{ route('variants.generate.store') }}" class="max-w-3xl space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    @csrf
    <div>
        <label class="block text-sm font-medium text-slate-700">Product</label>
        <select name="product_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            @foreach ($products as $product)
                <option value="{{ $product->id }}">{{ $product->name }}</option>
            @endforeach
        </select>
    </div>

    <div>
        <label class="block text-sm font-medium text-slate-700">Attributes (JSON)</label>
        <textarea name="attributes_json" rows="6" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm" placeholder='{"Size":["S","M","L"],"Color":["Black","Blue"]}'></textarea>
        <p class="mt-1 text-xs text-slate-500">Use one key per attribute and an array of values.</p>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div>
            <label class="block text-sm font-medium text-slate-700">Stock quantity</label>
            <input name="stock_quantity" type="number" step="0.001" value="0" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Price adjustment</label>
            <input name="price_adjustment" type="number" step="0.01" value="0" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Selling price (optional)</label>
            <input name="selling_price" type="number" step="0.01" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
    </div>

    <div>
        <label class="block text-sm font-medium text-slate-700">Cost price (optional)</label>
        <input name="cost_price" type="number" step="0.01" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
    </div>

    <div class="flex gap-2">
        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">Generate</button>
        <a href="{{ route('variants.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Cancel</a>
    </div>
</form>
@endsection