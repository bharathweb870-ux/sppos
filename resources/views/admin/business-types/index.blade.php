@extends('layouts.admin')

@section('title', 'Business types - Platform Admin')
@section('heading', 'Business types')

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Business types</h1>
            <p class="mt-1 text-sm text-slate-500">Type, category and POS template mapping.</p>
        </div>
        <a href="{{ route('admin.business-types.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">New type</a>
    </div>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <select name="category" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
            <option value="">All categories</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected($filters['category'] === $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
        <button type="submit" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium hover:bg-slate-50">Filter</button>
    </form>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-4 py-3">Type</th>
                    <th class="px-4 py-3">Category</th>
                    <th class="px-4 py-3">POS template</th>
                    <th class="px-4 py-3 text-right">Businesses</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($types as $type)
                    <tr>
                        <td class="px-4 py-3">
                            <p class="font-medium text-slate-900">{{ $type->name }}</p>
                            <p class="text-xs text-slate-500">{{ $type->slug }}</p>
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ $type->category?->name ?? '—' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $type->posTemplate?->name ?? '—' }}</td>
                        <td class="px-4 py-3 text-right text-slate-700">{{ $type->businesses_count }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $type->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                {{ $type->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex justify-end gap-3">
                                <a href="{{ route('admin.business-types.edit', $type) }}" class="text-sm font-medium text-blue-600 hover:underline">Edit</a>
                                <form method="POST" action="{{ route('admin.business-types.toggle', $type) }}">
                                    @csrf
                                    <button type="submit" class="text-sm font-medium text-slate-600 hover:underline">{{ $type->is_active ? 'Deactivate' : 'Activate' }}</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-slate-500">No business types found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
