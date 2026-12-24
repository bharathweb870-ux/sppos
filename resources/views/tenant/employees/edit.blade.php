@extends('layouts.app')

@section('title', 'Edit employee - '.$business->name)

@section('content')
    <div class="mb-6">
        <a href="{{ route('employees.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All employees</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">Edit employee: {{ $employee->user->name }}</h1>
        <p class="mt-1 text-sm text-slate-500">{{ $employee->user->email }} &middot; {{ $employee->employee_code }}</p>
    </div>

    <form method="POST" action="{{ route('employees.update', $employee) }}"
          class="grid max-w-2xl gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2">
        @csrf
        @method('PUT')

        <div class="sm:col-span-2">
            <label for="name" class="block text-sm font-medium text-slate-700">Full name</label>
            <input id="name" name="name" type="text" required value="{{ old('name', $employee->user->name) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>

        <div class="sm:col-span-2">
            <label for="role" class="block text-sm font-medium text-slate-700">Role</label>
            <select id="role" name="role" required
                    class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                @foreach ($roles as $role)
                    <option value="{{ $role->slug }}" @selected(old('role', $currentRoleSlug) === $role->slug)>{{ $role->name }}</option>
                @endforeach
            </select>
        </div>

        <fieldset class="sm:col-span-2">
            <legend class="text-sm font-medium text-slate-700">Branches this employee can use</legend>
            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                @foreach ($branches as $branch)
                    <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-700">
                        <input type="checkbox" name="branch_ids[]" value="{{ $branch->id }}"
                               @checked(in_array($branch->id, (array) old('branch_ids', $currentBranchIds), true))
                               class="rounded border-slate-300">
                        {{ $branch->name }}
                        @if ($branch->is_default)
                            <span class="text-xs text-slate-400">(default)</span>
                        @endif
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="sm:col-span-2">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save employee</button>
        </div>
    </form>
@endsection
