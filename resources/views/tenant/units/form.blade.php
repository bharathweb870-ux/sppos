@extends('layouts.app')
@section('title', ($unit ? 'Edit unit' : 'Add unit').' - '.$business->name)
@section('content')
<div class="mb-6">
    <a href="{{ route('units.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All units</a>
    <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $unit ? 'Edit unit: '.$unit->name : 'Add unit' }}</h1>
</div>
<form method="POST" action="{{ $unit ? route('units.update', $unit) : route('units.store') }}" class="grid max-w-xl gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2">
    @csrf
    @if ($unit) @method('PUT') @endif
    <div>
        <label for="name" class="block text-sm font-medium text-slate-700">Unit name</label>
        <input id="name" name="name" type="text" required value="{{ old('name', $unit?->name) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
    </div>
    <div>
        <label for="abbreviation" class="block text-sm font-medium text-slate-700">Abbreviation</label>
        <input id="abbreviation" name="abbreviation" type="text" required value="{{ old('abbreviation', $unit?->abbreviation) }}" placeholder="ctn" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
    </div>
    <div>
        <label for="category" class="block text-sm font-medium text-slate-700">Category</label>
        <select id="category" name="category" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            @foreach (\App\Models\Unit::CATEGORIES as $category)
                <option value="{{ $category }}" @selected(old('category', $unit?->category ?? 'count') === $category)>{{ ucfirst($category) }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="conversion_factor" class="block text-sm font-medium text-slate-700">Conversion factor to base</label>
        <input id="conversion_factor" name="conversion_factor" type="number" step="0.000001" min="0.000001" required value="{{ old('conversion_factor', $unit?->conversion_factor ?? '1') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        <p class="mt-1 text-xs text-slate-500">Example: 1 carton = 12 pieces, so factor is 12.</p>
    </div>
    <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="is_base" value="1" @checked(old('is_base', $unit?->is_base ?? false)) class="rounded border-slate-300"> This is a base unit</label>
    <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="allows_decimal" value="1" @checked(old('allows_decimal', $unit?->allows_decimal ?? true)) class="rounded border-slate-300"> Allows decimal quantities</label>
    <label class="flex items-center gap-2 text-sm text-slate-700 sm:col-span-2"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $unit?->is_active ?? true)) class="rounded border-slate-300"> Unit is active</label>
    <div class="sm:col-span-2"><button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">{{ $unit ? 'Save unit' : 'Add unit' }}</button></div>
</form>
@if ($unit)
    <form method="POST" action="{{ route('units.destroy', $unit) }}" class="mt-6 max-w-xl" data-confirm="Delete this unit?">
        @csrf @method('DELETE')
        <button class="rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50">Delete unit</button>
    </form>
@endif
@endsection
