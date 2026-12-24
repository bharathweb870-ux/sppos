@extends('layouts.app')
@section('title', 'Register batch - '.$business->name)
@section('content')
<div class="mb-6">
    <a href="{{ route('batches.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Batches</a>
    <h1 class="mt-1 text-2xl font-semibold text-slate-900">Register batch</h1>
</div>
<form method="POST" action="{{ route('batches.store') }}" class="grid max-w-2xl gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2">
@csrf
<div class="sm:col-span-2"><label class="block text-sm font-medium text-slate-700">Product</label><select name="product_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">@foreach ($products as $p)<option value="{{ $p->id }}" @selected((int) old('product_id') === $p->id)>{{ $p->name }} ({{ $p->sku }})</option>@endforeach</select></div>
<div><label class="block text-sm font-medium text-slate-700">Branch</label><select name="branch_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">@foreach ($branches as $b)<option value="{{ $b->id }}" @selected((int) old('branch_id') === $b->id)>{{ $b->name }}</option>@endforeach</select></div>
<div><label class="block text-sm font-medium text-slate-700">Supplier</label><select name="supplier_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">No supplier</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected((int) old('supplier_id') === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
<div><label class="block text-sm font-medium text-slate-700">Batch number</label><input name="batch_number" value="{{ old('batch_number') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Purchase reference</label><input name="purchase_reference" value="{{ old('purchase_reference') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Manufacturing date</label><input name="manufacturing_date" type="date" value="{{ old('manufacturing_date') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Expiry date</label><input name="expiry_date" type="date" value="{{ old('expiry_date') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Quantity received</label><input name="quantity" type="number" step="0.001" min="0" required value="{{ old('quantity') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Cost price per unit</label><input name="cost_price" type="number" step="0.01" min="0" value="{{ old('cost_price') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div class="sm:col-span-2"><label class="block text-sm font-medium text-slate-700">Notes</label><input name="notes" value="{{ old('notes') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div class="flex gap-2 sm:col-span-2"><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">Register</button><a href="{{ route('batches.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Cancel</a></div>
</form>
@endsection
