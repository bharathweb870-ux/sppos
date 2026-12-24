@extends('layouts.app')

@section('title', 'Roles & permissions - '.$business->name)

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Roles & permissions</h1>
            <p class="mt-1 text-sm text-slate-500">Roles decide what each staff member can see and do.</p>
        </div>
        @if ($tenantContext->hasPermission('roles.create'))
            <a href="{{ route('roles.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">New role</a>
        @endif
    </div>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-4 py-3">Role</th>
                    <th class="px-4 py-3">Type</th>
                    <th class="px-4 py-3 text-right">Permissions</th>
                    <th class="px-4 py-3 text-right">Staff</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($roles as $role)
                    <tr>
                        <td class="px-4 py-3">
                            <p class="font-medium text-slate-900">{{ $role->name }}</p>
                            <p class="text-xs text-slate-500">{{ $role->description }}</p>
                        </td>
                        <td class="px-4 py-3">
                            @if ($role->is_system)
                                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">System</span>
                            @else
                                <span class="rounded-full bg-blue-50 px-2.5 py-1 text-xs font-medium text-blue-700">Custom</span>
                            @endif
                            <span class="ml-1 rounded-full px-2.5 py-1 text-xs font-medium {{ $role->isPosInterface() ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-50 text-slate-600' }}">
                                {{ $role->isPosInterface() ? 'Cashier POS' : 'Admin' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right text-slate-600">
                            {{ $role->slug === 'owner' ? 'All' : $role->permissions_count }}
                        </td>
                        <td class="px-4 py-3 text-right text-slate-600">{{ $userCounts[$role->id] ?? 0 }}</td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap justify-end gap-2">
                                @if ($tenantContext->hasPermission('roles.edit') && $role->slug !== 'owner')
                                    <a href="{{ route('roles.edit', $role) }}" class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Edit</a>
                                @endif
                                @if ($tenantContext->hasPermission('roles.delete') && ! $role->is_system)
                                    <form method="POST" action="{{ route('roles.destroy', $role) }}"
                                          data-confirm="Delete role {{ $role->name }}? This cannot be undone.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded-lg border border-red-300 px-2.5 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Delete</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
