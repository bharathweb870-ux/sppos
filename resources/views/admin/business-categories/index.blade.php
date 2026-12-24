@extends('layouts.admin')

@section('title', 'Business categories - Platform Admin')
@section('heading', 'Business categories')

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Business categories</h1>
            <p class="mt-1 text-sm text-slate-500">Top-level groups for business types.</p>
        </div>
        <a href="{{ route('admin.business-categories.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">New category</a>
    </div>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-4 py-3">Category</th>
                    <th class="px-4 py-3">Slug</th>
                    <th class="px-4 py-3 text-right">Types</th>
                    <th class="px-4 py-3 text-right">Order</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($categories as $category)
                    <tr>
                        <td class="px-4 py-3">
                            <p class="font-medium text-slate-900">{{ $category->name }}</p>
                            @if ($category->description)<p class="text-xs text-slate-500">{{ $category->description }}</p>@endif
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ $category->slug }}</td>
                        <td class="px-4 py-3 text-right text-slate-700">{{ $category->types_count }}</td>
                        <td class="px-4 py-3 text-right text-slate-700">{{ $category->sort_order }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $category->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                {{ $category->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex justify-end gap-3">
                                <a href="{{ route('admin.business-categories.edit', $category) }}" class="text-sm font-medium text-blue-600 hover:underline">Edit</a>
                                <form method="POST" action="{{ route('admin.business-categories.toggle', $category) }}">
                                    @csrf
                                    <button type="submit" class="text-sm font-medium text-slate-600 hover:underline">{{ $category->is_active ? 'Deactivate' : 'Activate' }}</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-slate-500">No categories yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
