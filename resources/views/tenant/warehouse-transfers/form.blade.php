@extends('layouts.app')
@section('title', 'New warehouse transfer - '.$business->name)
@section('content')
<div class="mb-6">
    <a href="{{ route('warehouse-transfers.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Warehouse transfers</a>
    <h1 class="mt-1 text-2xl font-semibold text-slate-900">New warehouse transfer</h1>
</div>
<form method="POST" action="{{ route('warehouse-transfers.store') }}" class="space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    @csrf
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="block text-sm font-medium text-slate-700">Source warehouse</label>
            <select name="from_warehouse_id" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">Select source</option>
                @foreach ($warehouses as $warehouse)
                    <option value="{{ $warehouse->id }}" @selected((int) old('from_warehouse_id') === $warehouse->id)>{{ $warehouse->name }} ({{ $warehouse->branch?->name }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Destination warehouse</label>
            <select name="to_warehouse_id" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">Select destination</option>
                @foreach ($warehouses as $warehouse)
                    <option value="{{ $warehouse->id }}" @selected((int) old('to_warehouse_id') === $warehouse->id)>{{ $warehouse->name }} ({{ $warehouse->branch?->name }})</option>
                @endforeach
            </select>
        </div>
        <div class="sm:col-span-2">
            <label class="block text-sm font-medium text-slate-700">Note</label>
            <input name="note" type="text" value="{{ old('note') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
    </div>
    <div>
        <h2 class="text-sm font-semibold text-slate-900">Products</h2>
        <div class="mt-2 grid gap-2 sm:grid-cols-2">
            @for ($i = 0; $i < 3; $i++)
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                    <select name="items[{{ $i }}][product_id]" class="col-span-2 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Select product</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" @selected((int) old("items.$i.product_id") === $product->id)>{{ $product->name }} ({{ $product->sku }})</option>
                        @endforeach
                    </select>
                    <input name="items[{{ $i }}][quantity]" type="number" step="0.001" min="0.001" value="{{ old("items.$i.quantity") }}" placeholder="Qty" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </div>
            @endfor
        </div>
        <p class="mt-1 text-xs text-slate-500">Leave unused rows blank.</p>
    </div>
    <div class="flex gap-2">
        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save draft</button>
        <a href="{{ route('warehouse-transfers.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Cancel</a>
    </div>
</form>
@endsection
