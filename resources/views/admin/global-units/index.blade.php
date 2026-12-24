@extends('layouts.admin')
@section('title', 'Global units')
@section('heading', 'Global unit definitions')
@section('content')
<div class="mb-6">
    <h1 class="text-2xl font-semibold text-slate-900">Global unit definitions</h1>
    <p class="mt-1 text-sm text-slate-500">Units seeded here are available to every tenant. Tenants may add their own units.</p>
</div>
<div class="grid gap-6 lg:grid-cols-3">
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="text-base font-semibold text-slate-900">Add global unit</h2>
        <form method="POST" action="{{ route('admin.global-units.store') }}" class="mt-4 space-y-3">
            @csrf
            <div><label class="block text-sm font-medium text-slate-700">Name</label><input name="name" required value="{{ old('name') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label class="block text-sm font-medium text-slate-700">Abbreviation</label><input name="abbreviation" required value="{{ old('abbreviation') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Category</label>
                <select name="category" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach ($categories as $category)
                        <option value="{{ $category }}" @selected(old('category', 'count') === $category)>{{ ucfirst($category) }}</option>
                    @endforeach
                </select>
            </div>
            <div><label class="block text-sm font-medium text-slate-700">Conversion factor</label><input name="conversion_factor" type="number" step="0.000001" min="0.000001" required value="{{ old('conversion_factor', '1') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="is_base" value="1" class="rounded border-slate-300"> Base unit</label>
            <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="allows_decimal" value="1" checked class="rounded border-slate-300"> Allows decimals</label>
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add unit</button>
        </form>
    </section>
    <section class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm lg:col-span-2">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr><th class="px-4 py-3">Unit</th><th class="px-4 py-3">Category</th><th class="px-4 py-3 text-right">Factor</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($units as $unit)
                    <tr>
                        <td class="px-4 py-3 font-medium text-slate-900">{{ $unit->name }} <span class="text-xs text-slate-500">({{ $unit->abbreviation }})</span></td>
                        <td class="px-4 py-3">
                            <form method="POST" action="{{ route('admin.global-units.update', $unit) }}" class="flex flex-wrap items-center gap-2">
                                @csrf @method('PUT')
                                <select name="category" class="rounded border border-slate-300 px-2 py-1 text-xs">
                                    @foreach ($categories as $category)
                                        <option value="{{ $category }}" @selected($unit->category === $category)>{{ ucfirst($category) }}</option>
                                    @endforeach
                                </select>
                                <input name="name" value="{{ $unit->name }}" class="w-28 rounded border border-slate-300 px-2 py-1 text-xs">
                                <input name="conversion_factor" type="number" step="0.000001" min="0.000001" value="{{ $unit->conversion_factor }}" class="w-24 rounded border border-slate-300 px-2 py-1 text-xs">
                                <input type="hidden" name="is_base" value="0"><label class="flex items-center gap-1 text-xs"><input type="checkbox" name="is_base" value="1" @checked($unit->is_base) class="rounded border-slate-300">Base</label>
                                <input type="hidden" name="allows_decimal" value="0"><label class="flex items-center gap-1 text-xs"><input type="checkbox" name="allows_decimal" value="1" @checked($unit->allows_decimal) class="rounded border-slate-300">Decimal</label>
                                <input type="hidden" name="is_active" value="0"><label class="flex items-center gap-1 text-xs"><input type="checkbox" name="is_active" value="1" @checked($unit->is_active) class="rounded border-slate-300">Active</label>
                                <button class="rounded bg-slate-100 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-200">Save</button>
                            </form>
                        </td>
                        <td class="px-4 py-3 text-right text-slate-600">{{ rtrim(rtrim(number_format((float) $unit->conversion_factor, 6), '0'), '.') }}</td>
                        <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $unit->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $unit->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td class="px-4 py-3 text-right">
                            <form method="POST" action="{{ route('admin.global-units.destroy', $unit) }}" data-confirm="Delete unit {{ $unit->name }}?">
                                @csrf @method('DELETE')
                                <button class="text-sm font-medium text-red-600 hover:underline">Delete</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
</div>
@endsection
