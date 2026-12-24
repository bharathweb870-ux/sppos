@extends('layouts.admin')

@section('title', ($category->exists ? 'Edit category' : 'New category').' - Platform Admin')
@section('heading', $category->exists ? 'Edit category' : 'New category')

@section('content')
    <div class="mb-6">
        <a href="{{ route('admin.business-categories.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All categories</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $category->exists ? 'Edit category: '.$category->name : 'New category' }}</h1>
    </div>

    <form method="POST" action="{{ $category->exists ? route('admin.business-categories.update', $category) : route('admin.business-categories.store') }}"
          class="grid max-w-3xl gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2">
        @csrf
        @if ($category->exists) @method('PUT') @endif

        <div>
            <label class="block text-sm font-medium text-slate-700">Category name</label>
            <input name="name" type="text" required value="{{ old('name', $category->name) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Slug</label>
            <input name="slug" type="text" required value="{{ old('slug', $category->slug) }}" placeholder="e.g. retail-fashion" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div class="sm:col-span-2">
            <label class="block text-sm font-medium text-slate-700">Description</label>
            <input name="description" type="text" value="{{ old('description', $category->description) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Sort order</label>
            <input name="sort_order" type="number" min="0" value="{{ old('sort_order', $category->sort_order ?? 0) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div class="flex items-end">
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $category->is_active)) class="rounded border-slate-300">
                Category is active
            </label>
        </div>
        <div class="sm:col-span-2">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">{{ $category->exists ? 'Save category' : 'Create category' }}</button>
        </div>
    </form>
@endsection
