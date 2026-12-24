@extends('layouts.app')
@section('title', ($item ? 'Edit' : 'New').' service - '.$business->name)
@section('content')
<div class="mx-auto max-w-2xl">
    <h1 class="mb-4 text-2xl font-semibold text-slate-900">{{ $item ? 'Edit service' : 'New service' }}</h1>
    <form method="POST" action="{{ $item ? route('service.catalogue.update', $item) : route('service.catalogue.store') }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        @if ($item) @method('PUT') @endif
        <div><label class="block text-sm font-medium text-slate-700">Code</label><input name="code" value="{{ old('code', $item->code ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        <div><label class="block text-sm font-medium text-slate-700">Name *</label><input name="name" value="{{ old('name', $item->name ?? '') }}" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        <div><label class="block text-sm font-medium text-slate-700">Category</label><input name="category" value="{{ old('category', $item->category ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        <div><label class="block text-sm font-medium text-slate-700">Description</label><textarea name="description" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" rows="2">{{ old('description', $item->description ?? '') }}</textarea></div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div><label class="block text-sm font-medium text-slate-700">Duration (min)</label><input name="duration_minutes" type="number" value="{{ old('duration_minutes', $item->duration_minutes ?? 60) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Base price</label><input name="base_price" type="number" step="0.01" value="{{ old('base_price', $item->base_price ?? 0) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Tax rate %</label><input name="tax_rate" type="number" step="0.01" value="{{ old('tax_rate', $item->tax_rate ?? 0) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        </div>
        <div><label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" {{ old('is_active', $item->is_active ?? true) ? 'checked' : '' }}> Active</label></div>
        <div class="flex gap-2"><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save</button><a href="{{ route('service.catalogue.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</a></div>
    </form>
</div>
@endsection
