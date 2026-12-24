@extends('layouts.app')
@section('title', 'Add variant - '.$business->name)
@section('content')
<h1 class="mb-4 text-2xl font-semibold text-slate-900">Add variant</h1>
<form method="POST" action="{{ route('variants.store') }}" class="max-w-2xl space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
@csrf
<div><label class="block text-sm font-medium text-slate-700">Product</label><select name="product_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">@foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
<div><label class="block text-sm font-medium text-slate-700">Size</label><input name="size" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Color</label><input name="color" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
</div>
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
<div><label class="block text-sm font-medium text-slate-700">SKU</label><input name="sku" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Barcode</label><input name="barcode" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
</div>
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
<div><label class="block text-sm font-medium text-slate-700">Price adjustment</label><input name="price_adjustment" type="number" step="0.01" value="0" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Stock quantity</label><input name="stock_quantity" type="number" step="0.001" value="0" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
</div>
<div class="flex gap-2"><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">Add</button><a href="{{ route('variants.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Cancel</a></div>
</form>
@endsection