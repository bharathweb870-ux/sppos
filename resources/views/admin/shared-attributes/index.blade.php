@extends('layouts.admin')
@section('title', 'Shared attributes')
@section('heading', 'Shared product attributes')
@section('content')
<div class="mb-6">
    <h1 class="text-2xl font-semibold text-slate-900">Shared product attributes</h1>
    <p class="mt-1 text-sm text-slate-500">Global attribute definitions available to every tenant's products. Tenants can also create their own attributes.</p>
</div>
<div class="grid gap-6 lg:grid-cols-3">
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:col-span-1">
        <h2 class="text-base font-semibold text-slate-900">Add shared attribute</h2>
        <form method="POST" action="{{ route('admin.shared-attributes.store') }}" class="mt-4 space-y-3">
            @csrf
            <div>
                <label class="block text-sm font-medium text-slate-700">Name</label>
                <input name="name" type="text" required value="{{ old('name') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Input type</label>
                <select name="input_type" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach (\App\Models\ProductAttributeDefinition::INPUT_TYPES as $type)
                        <option value="{{ $type }}" @selected(old('input_type', 'text') === $type)>{{ ucfirst($type) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Options (comma separated)</label>
                <input name="options" type="text" value="{{ old('options') }}" placeholder="XS, S, M, L" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Description</label>
                <input name="description" type="text" value="{{ old('description') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add attribute</button>
        </form>
    </section>
    <section class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm lg:col-span-2">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr><th class="px-4 py-3">Attribute</th><th class="px-4 py-3">Type</th><th class="px-4 py-3">Options</th><th class="px-4 py-3">Tenant values</th><th class="px-4 py-3"></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($attributes as $attribute)
                    <tr>
                        <td class="px-4 py-3 font-medium text-slate-900">{{ $attribute->name }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $attribute->input_type }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $attribute->options ? implode(', ', $attribute->options) : '-' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $attribute->values_count }}</td>
                        <td class="px-4 py-3 text-right">
                            <form method="POST" action="{{ route('admin.shared-attributes.destroy', $attribute) }}" data-confirm="Delete shared attribute {{ $attribute->name }}?">
                                @csrf @method('DELETE')
                                <button class="text-sm font-medium text-red-600 hover:underline">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">No shared attributes yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</div>
@endsection
