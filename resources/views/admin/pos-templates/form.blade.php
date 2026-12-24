@extends('layouts.admin')

@section('title', ($template->exists ? 'Edit POS template' : 'New POS template').' - Platform Admin')
@section('heading', $template->exists ? 'Edit POS template' : 'New POS template')

@section('content')
    <div class="mb-6">
        <a href="{{ route('admin.pos-templates.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All POS templates</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $template->exists ? 'Edit template: '.$template->name : 'New POS template' }}</h1>
    </div>

    <form method="POST" action="{{ $template->exists ? route('admin.pos-templates.update', $template) : route('admin.pos-templates.store') }}"
          class="grid max-w-3xl gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2">
        @csrf
        @if ($template->exists) @method('PUT') @endif

        <div>
            <label class="block text-sm font-medium text-slate-700">Template name</label>
            <input name="name" type="text" required value="{{ old('name', $template->name) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Key</label>
            <input name="key" type="text" required value="{{ old('key', $template->key) }}" placeholder="e.g. restaurant-pos" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div class="sm:col-span-2">
            <label class="block text-sm font-medium text-slate-700">Description</label>
            <input name="description" type="text" value="{{ old('description', $template->description) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Layout key</label>
            <input name="layout_key" type="text" required value="{{ old('layout_key', $template->layout_key) }}" placeholder="e.g. restaurant_grid" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Receipt format</label>
            <select name="receipt_format" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                @foreach (['58mm', '80mm', 'a4'] as $format)
                    <option value="{{ $format }}" @selected(old('receipt_format', $template->receipt_format) === $format)>{{ strtoupper($format) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Inventory mode</label>
            <select name="inventory_mode" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                @foreach (['standard' => 'Standard quantity', 'batch_expiry' => 'Batch and expiry', 'variant' => 'Variant stock', 'serial' => 'Serial / IMEI', 'unit_conversion' => 'Unit conversion', 'rental' => 'Rental asset', 'non_stock' => 'Non-stock service'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('inventory_mode', $template->inventory_mode) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="sm:col-span-2">
            <label class="block text-sm font-medium text-slate-700">Default modules (comma separated)</label>
            <input name="default_modules" type="text" value="{{ old('default_modules', is_array($template->default_modules) ? implode(', ', $template->default_modules) : '') }}" placeholder="restaurant, grocery" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div class="sm:col-span-2">
            <label class="block text-sm font-medium text-slate-700">Default product attributes (comma separated)</label>
            <input name="default_attributes" type="text" value="{{ old('default_attributes', is_array($template->default_attributes) ? implode(', ', $template->default_attributes) : '') }}" placeholder="brand, size, colour" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div class="sm:col-span-2">
            <label class="block text-sm font-medium text-slate-700">Default units (comma separated)</label>
            <input name="default_units" type="text" value="{{ old('default_units', is_array($template->default_units) ? implode(', ', $template->default_units) : '') }}" placeholder="pcs, kg, box" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div class="sm:col-span-2">
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $template->is_active)) class="rounded border-slate-300">
                Template is active
            </label>
        </div>
        <div class="sm:col-span-2">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">{{ $template->exists ? 'Save template' : 'Create template' }}</button>
        </div>
    </form>
@endsection
