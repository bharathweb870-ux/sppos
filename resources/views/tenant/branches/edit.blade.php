@extends('layouts.app')

@section('title', 'Edit branch - '.$business->name)

@section('content')
    <div class="mb-6">
        <a href="{{ route('branches.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All branches</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">Edit branch: {{ $branch->name }}</h1>
    </div>

    <form method="POST" action="{{ route('branches.update', $branch) }}"
          class="grid max-w-2xl gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2">
        @csrf
        @method('PUT')

        <div>
            <label for="name" class="block text-sm font-medium text-slate-700">Branch name</label>
            <input id="name" name="name" type="text" required value="{{ old('name', $branch->name) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>
        <div>
            <label for="code" class="block text-sm font-medium text-slate-700">Branch code</label>
            <input id="code" name="code" type="text" required value="{{ old('code', $branch->code) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm uppercase focus:border-slate-900 focus:outline-none">
        </div>
        <div>
            <label for="address" class="block text-sm font-medium text-slate-700">Address</label>
            <input id="address" name="address" type="text" value="{{ old('address', $branch->address) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>
        <div>
            <label for="phone" class="block text-sm font-medium text-slate-700">Phone</label>
            <input id="phone" name="phone" type="text" value="{{ old('phone', $branch->phone) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>

        <div class="sm:col-span-2">
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $branch->is_active)) class="rounded border-slate-300">
                Branch is active
            </label>
            @if ($branch->is_default)
                <p class="mt-1 text-xs text-slate-500">The default branch always stays active.</p>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-3 sm:col-span-2">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save branch</button>
        </div>
    </form>

    @if ($tenantContext->hasPermission('branches.delete') && ! $branch->is_default)
        <div class="mt-6 max-w-2xl rounded-2xl border border-red-200 bg-red-50 p-5">
            <h2 class="text-sm font-semibold text-red-900">Delete this branch</h2>
            <p class="mt-1 text-sm text-red-800">Deleting cannot be undone. A branch with staff cannot be deleted.</p>
            <form method="POST" action="{{ route('branches.destroy', $branch) }}" class="mt-3"
                  data-confirm="Delete branch {{ $branch->name }}? This cannot be undone.">
                @csrf
                @method('DELETE')
                <button type="submit" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Delete branch</button>
            </form>
        </div>
    @endif
@endsection
