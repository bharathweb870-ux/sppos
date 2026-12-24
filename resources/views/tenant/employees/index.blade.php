@extends('layouts.app')

@section('title', 'Employees - '.$business->name)

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Employees</h1>
            <p class="mt-1 text-sm text-slate-500">
                Employees: {{ $entitlements->employeeCount($business) }} of
                {{ $entitlements->employeeLimit($business) ?? 'unlimited' }} allowed by your plan.
            </p>
        </div>
        @if ($tenantContext->hasPermission('employees.create'))
            <a href="{{ route('employees.create') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add employee</a>
        @endif
    </div>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-4 py-3">Employee</th>
                    <th class="px-4 py-3">Code</th>
                    <th class="px-4 py-3">Roles</th>
                    <th class="px-4 py-3">Branches</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($employees as $employee)
                    <tr>
                        <td class="px-4 py-3">
                            <p class="font-medium text-slate-900">{{ $employee->user->name }}</p>
                            <p class="text-xs text-slate-500">{{ $employee->user->email }}</p>
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ $employee->employee_code }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ implode(', ', $rolesByUser[$employee->user_id] ?? []) ?: '—' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ implode(', ', $branchesByUser[$employee->user_id] ?? []) ?: '—' }}</td>
                        <td class="px-4 py-3">
                            @if ($employee->status === 'active')
                                <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">Active</span>
                            @else
                                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">Inactive</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap justify-end gap-2">
                                @if ($tenantContext->hasPermission('employees.edit'))
                                    <a href="{{ route('employees.edit', $employee) }}" class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Edit</a>
                                    @if ($employee->status === 'active')
                                        <form method="POST" action="{{ route('employees.reset-access', $employee) }}"
                                              data-confirm="Send a password reset link to {{ $employee->user->email }}?">
                                            @csrf
                                            <button type="submit" class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Reset access</button>
                                        </form>
                                    @endif
                                @endif

                                @if ($tenantContext->hasPermission('employees.delete'))
                                    @if ($employee->status === 'active')
                                        <form method="POST" action="{{ route('employees.deactivate', $employee) }}"
                                              data-confirm="Deactivate {{ $employee->user->name }}? They will lose access to this business immediately.">
                                            @csrf
                                            <button type="submit" class="rounded-lg bg-red-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-red-700">Deactivate</button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('employees.activate', $employee) }}"
                                              data-confirm="Activate {{ $employee->user->name }}? They will get access to this business again.">
                                            @csrf
                                            <button type="submit" class="rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-emerald-700">Activate</button>
                                        </form>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-slate-500">
                            No employees yet.
                            @if ($tenantContext->hasPermission('employees.create'))
                                <a href="{{ route('employees.create') }}" class="font-medium text-slate-900 underline">Add the first employee</a>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
