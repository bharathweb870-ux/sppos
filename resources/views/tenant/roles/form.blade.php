@extends('layouts.app')

@section('title', ($role->exists ? 'Edit role' : 'New role').' - '.$business->name)

@section('content')
    <div class="mb-6">
        <a href="{{ route('roles.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All roles</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $role->exists ? 'Edit role: '.$role->name : 'New role' }}</h1>
        @if ($role->exists && $role->is_system)
            <p class="mt-1 text-sm text-slate-500">This is a system role. You can change its permissions, but it cannot be deleted.</p>
        @endif
    </div>

    @php($checked = old('permissions', $selected))

    <form method="POST" action="{{ $role->exists ? route('roles.update', $role) : route('roles.store') }}"
          class="max-w-4xl space-y-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        @if ($role->exists)
            @method('PUT')
        @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="name" class="block text-sm font-medium text-slate-700">Role name</label>
                <input id="name" name="name" type="text" required value="{{ old('name', $role->name) }}"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            </div>
            <div>
                <label for="description" class="block text-sm font-medium text-slate-700">Description</label>
                <input id="description" name="description" type="text" value="{{ old('description', $role->description) }}"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            </div>
            <div>
                <label for="interface" class="block text-sm font-medium text-slate-700">Interface</label>
                <select id="interface" name="interface" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                    <option value="admin" @selected(old('interface', $role->interface ?? 'admin') === 'admin')>Admin Management</option>
                    <option value="pos" @selected(old('interface', $role->interface) === 'pos')>Cashier POS</option>
                </select>
                <p class="mt-1 text-xs text-slate-500">Cashier POS users get the POS interface and cannot open Admin pages.</p>
            </div>
        </div>

        <div>
            <h2 class="text-sm font-semibold text-slate-800">Permissions</h2>
            <p class="mt-1 text-xs text-slate-500">Select what this role can do.</p>

            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                @foreach ($modules as $moduleKey => $module)
                    <fieldset class="rounded-xl border border-slate-200 p-4">
                        <legend class="px-1 text-sm font-medium text-slate-800">{{ $module['label'] }}</legend>
                        <div class="mt-2 space-y-1.5">
                            @foreach ($module['permissions'] as $action => $label)
                                @php($slug = $moduleKey.'.'.$action)
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input type="checkbox" name="permissions[]" value="{{ $slug }}"
                                           @checked(in_array($slug, (array) $checked, true))
                                           class="rounded border-slate-300">
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </div>
        </div>

        <div>
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">
                {{ $role->exists ? 'Save role' : 'Create role' }}
            </button>
        </div>
    </form>
@endsection
