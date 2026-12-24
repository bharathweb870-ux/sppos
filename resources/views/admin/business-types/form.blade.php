@extends('layouts.admin')

@section('title', ($type->exists ? 'Edit business type' : 'New business type').' - Platform Admin')
@section('heading', $type->exists ? 'Edit business type' : 'New business type')

@section('content')
    <div class="mb-6">
        <a href="{{ route('admin.business-types.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All business types</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $type->exists ? 'Edit type: '.$type->name : 'New business type' }}</h1>
    </div>

    <form method="POST" action="{{ $type->exists ? route('admin.business-types.update', $type) : route('admin.business-types.store') }}"
          class="grid max-w-3xl gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2">
        @csrf
        @if ($type->exists) @method('PUT') @endif

        <div>
            <label class="block text-sm font-medium text-slate-700">Type name</label>
            <input name="name" type="text" required value="{{ old('name', $type->name) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Slug</label>
            @if ($type->exists)
                <input type="text" value="{{ $type->slug }}" readonly class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-500">
                <p class="mt-1 text-xs text-slate-500">Existing slugs stay fixed to protect linked businesses.</p>
            @else
                <input name="slug" type="text" required value="{{ old('slug', $type->slug) }}" placeholder="e.g. pet-shop" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            @endif
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">Business category</label>
            <select name="business_category_id" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">Select a category</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((int) old('business_category_id', $type->business_category_id) === $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium text-slate-700">POS template</label>
            <select name="pos_template_id" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">Select a template</option>
                @foreach ($templates as $template)
                    <option value="{{ $template->id }}" @selected((int) old('pos_template_id', $type->pos_template_id) === $template->id)>{{ $template->name }} ({{ $template->key }})</option>
                @endforeach
            </select>
        </div>
        <div class="sm:col-span-2">
            <label class="block text-sm font-medium text-slate-700">Description</label>
            <input name="description" type="text" value="{{ old('description', $type->description) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <div class="sm:col-span-2">
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $type->is_active)) class="rounded border-slate-300">
                Type is active and can be selected during registration
            </label>
        </div>
        <div class="sm:col-span-2">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">{{ $type->exists ? 'Save type' : 'Create type' }}</button>
        </div>
    </form>
@endsection
