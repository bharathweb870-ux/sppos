@extends('layouts.app')

@section('title', 'Add employee - '.$business->name)

@section('content')
    <div class="mb-6">
        <a href="{{ route('employees.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All employees</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">Add employee</h1>
        <p class="mt-1 text-sm text-slate-500">
            Employees: {{ $entitlements->employeeCount($business) }} of
            {{ $entitlements->employeeLimit($business) ?? 'unlimited' }} allowed by your plan.
        </p>
    </div>

    @if ($entitlements->canAddEmployee($business))
        <form method="POST" action="{{ route('employees.store') }}"
              class="grid max-w-2xl gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2">
            @csrf

            <div>
                <label for="employee_name" class="block text-sm font-medium text-slate-700">Employee name</label>
                <input id="employee_name" name="employee_name" type="text" required value="{{ old('employee_name') }}"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            </div>
            <div>
                <label for="employee_email" class="block text-sm font-medium text-slate-700">Employee email</label>
                <input id="employee_email" name="employee_email" type="email" required value="{{ old('employee_email') }}"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            </div>
            <div>
                <label for="employee_role" class="block text-sm font-medium text-slate-700">Role</label>
                <select id="employee_role" name="employee_role" required
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                    <option value="">Select a role</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->slug }}" @selected(old('employee_role') === $role->slug)>{{ $role->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="employee_branch_id" class="block text-sm font-medium text-slate-700">Branch</label>
                <select id="employee_branch_id" name="employee_branch_id" required
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                    <option value="">Select a branch</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected((int) old('employee_branch_id') === $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="employee_password" class="block text-sm font-medium text-slate-700">Password (optional)</label>
                <input id="employee_password" name="employee_password" type="password" minlength="8"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                <p class="mt-1 text-xs text-slate-500">Set now, or leave blank to email a set-password link.</p>
            </div>
            <div>
                <label for="employee_password_confirmation" class="block text-sm font-medium text-slate-700">Confirm password</label>
                <input id="employee_password_confirmation" name="employee_password_confirmation" type="password" minlength="8"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
            </div>
            <div class="sm:col-span-2">
                <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add employee</button>
                <p class="mt-2 text-xs text-slate-500">A new user gets an email with a link to set a password only if no password is set here. Existing users keep their password.</p>
            </div>
        </form>
    @else
        <p class="max-w-2xl rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            Your current plan does not allow more employees. Upgrade your plan to add more.
        </p>
    @endif
@endsection
