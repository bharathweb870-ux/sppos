@extends('layouts.app')
@section('title', ($attribute ? 'Edit attribute' : 'Add attribute').' - '.$business->name)
@section('content')
<div class="mb-6">
    <a href="{{ route('attributes.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All attributes</a>
    <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $attribute ? 'Edit attribute: '.$attribute->name : 'Add attribute' }}</h1>
</div>
<form method="POST" action="{{ $attribute ? route('attributes.update', $attribute) : route('attributes.store') }}" class="grid max-w-xl gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    @csrf
    @if ($attribute) @method('PUT') @endif
    <div>
        <label for="name" class="block text-sm font-medium text-slate-700">Attribute name</label>
        <input id="name" name="name" type="text" required value="{{ old('name', $attribute?->name) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
    </div>
    <div>
        <label for="input_type" class="block text-sm font-medium text-slate-700">Input type</label>
        <select id="input_type" name="input_type" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            @foreach (\App\Models\ProductAttributeDefinition::INPUT_TYPES as $type)
                <option value="{{ $type }}" @selected(old('input_type', $attribute?->input_type ?? 'text') === $type)>{{ ucfirst($type) }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="options" class="block text-sm font-medium text-slate-700">Options (comma separated, optional)</label>
        <input id="options" name="options" type="text" value="{{ old('options', $attribute?->options ? implode(', ', $attribute->options) : '') }}" placeholder="XS, S, M, L, XL" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
    </div>
    <div>
        <label for="description" class="block text-sm font-medium text-slate-700">Description</label>
        <input id="description" name="description" type="text" value="{{ old('description', $attribute?->description) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
    </div>
    <label class="flex items-center gap-2 text-sm text-slate-700">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $attribute?->is_active ?? true)) class="rounded border-slate-300"> Attribute is active
    </label>
    <div><button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">{{ $attribute ? 'Save attribute' : 'Add attribute' }}</button></div>
</form>
@if ($attribute)
    <form method="POST" action="{{ route('attributes.destroy', $attribute) }}" class="mt-6 max-w-xl" data-confirm="Delete this attribute?">
        @csrf @method('DELETE')
        <button class="rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50">Delete attribute</button>
    </form>
@endif
@endsection
