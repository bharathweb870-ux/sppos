@extends('layouts.app')

@section('title', ($category ? 'Edit category' : 'Add category').' - '.$business->name)

@section('content')
    <div class="mb-6">
        <a href="{{ route('categories.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All categories</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $category ? 'Edit category: '.$category->name : 'Add category' }}</h1>
    </div>

    <form method="POST" action="{{ $category ? route('categories.update', $category) : route('categories.store') }}"
          class="grid max-w-xl gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        @if ($category)
            @method('PUT')
        @endif

        <div>
            <label for="name" class="block text-sm font-medium text-slate-700">Category name</label>
            <input id="name" name="name" type="text" required value="{{ old('name', $category?->name) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>

        <div>
            <label for="parent_id" class="block text-sm font-medium text-slate-700">Parent category</label>
            <select id="parent_id" name="parent_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                <option value="">Top level category</option>
                @foreach ($parents as $parent)
                    <option value="{{ $parent->id }}" @selected((string) old('parent_id', $category?->parent_id) === (string) $parent->id)>{{ $parent->name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="description" class="block text-sm font-medium text-slate-700">Description</label>
            <input id="description" name="description" type="text" value="{{ old('description', $category?->description) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>

        <div>
            <label for="sort_order" class="block text-sm font-medium text-slate-700">Display order</label>
            <input id="sort_order" name="sort_order" type="number" min="0" value="{{ old('sort_order', $category?->sort_order ?? 0) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>

        <div>
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $category?->is_active ?? true)) class="rounded border-slate-300">
                Category is active
            </label>
        </div>

        <div>
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">
                {{ $category ? 'Save category' : 'Add category' }}
            </button>
        </div>
    </form>

    @if ($category && $tenantContext->hasPermission('products.delete'))
        <div class="mt-6 max-w-xl rounded-2xl border border-red-200 bg-red-50 p-5">
            <h2 class="text-sm font-semibold text-red-900">Delete this category</h2>
            <p class="mt-1 text-sm text-red-800">A category that still has products cannot be deleted.</p>
            <form method="POST" action="{{ route('categories.destroy', $category) }}" class="mt-3"
                  data-confirm="Delete category {{ $category->name }}? This cannot be undone.">
                @csrf
                @method('DELETE')
                <button type="submit" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Delete category</button>
            </form>
        </div>
    @endif
@endsection
