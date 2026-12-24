@extends('layouts.app')
@section('title', 'Register serial - '.$business->name)
@section('content')
<div class="mb-6">
    <a href="{{ route('serials.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Serials</a>
    <h1 class="mt-1 text-2xl font-semibold text-slate-900">Register serial / IMEI</h1>
</div>
<form method="POST" action="{{ route('serials.store') }}" class="grid max-w-2xl gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2">
@csrf
<div><label class="block text-sm font-medium text-slate-700">Product</label><select name="product_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">@foreach ($products as $p)<option value="{{ $p->id }}" @selected((int) old('product_id') === $p->id)>{{ $p->name }} ({{ $p->sku }})</option>@endforeach</select></div>
<div><label class="block text-sm font-medium text-slate-700">Variant</label><select name="variant_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">No variant</option>@foreach ($variants as $v)<option value="{{ $v->id }}" @selected((int) old('variant_id') === $v->id)>{{ $v->product?->name }} — {{ $v->displayName() }}</option>@endforeach</select></div>
<div><label class="block text-sm font-medium text-slate-700">Branch</label><select name="branch_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">@foreach ($branches as $b)<option value="{{ $b->id }}" @selected((int) old('branch_id') === $b->id)>{{ $b->name }}</option>@endforeach</select></div>
<div><label class="block text-sm font-medium text-slate-700">Supplier</label><select name="supplier_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">No supplier</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected((int) old('supplier_id') === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
<div><label class="block text-sm font-medium text-slate-700">Serial number</label><input name="serial_number" required value="{{ old('serial_number') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">IMEI (optional)</label><input name="imei" value="{{ old('imei') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Purchase reference</label><input name="purchase_reference" value="{{ old('purchase_reference') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Cost price</label><input name="cost_price" type="number" step="0.01" min="0" value="{{ old('cost_price') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Selling price</label><input name="selling_price" type="number" step="0.01" min="0" value="{{ old('selling_price') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Warranty start</label><input name="warranty_start" type="date" value="{{ old('warranty_start') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Warranty end</label><input name="warranty_end" type="date" value="{{ old('warranty_end') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div class="sm:col-span-2"><label class="block text-sm font-medium text-slate-700">Notes</label><input name="notes" value="{{ old('notes') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div class="flex gap-2 sm:col-span-2"><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">Register</button><a href="{{ route('serials.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Cancel</a></div>
</form>
@endsection
