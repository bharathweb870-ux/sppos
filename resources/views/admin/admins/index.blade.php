@extends('layouts.admin')

@section('title', 'Platform admins - Platform Admin')
@section('heading', 'Platform admins')

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-slate-900">Platform administrators</h1>
        <p class="mt-1 text-sm text-slate-500">Create admin accounts and control their access.</p>
    </div>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-4 py-3">Admin</th>
                    <th class="px-4 py-3">Role</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Last login</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($admins as $adminRow)
                    <tr>
                        <td class="px-4 py-3">
                            <p class="font-medium text-slate-900">{{ $adminRow->name }}</p>
                            <p class="text-xs text-slate-500">{{ $adminRow->email }}</p>
                        </td>
                        <td class="px-4 py-3 text-slate-700">{{ $adminRow->roleLabel() }}</td>
                        <td class="px-4 py-3">
                            @if ($adminRow->is_active)
                                <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">Active</span>
                            @else
                                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">Inactive</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ $adminRow->last_login_at?->format('d M Y H:i') ?? 'Never' }}</td>
                        <td class="px-4 py-3">
                            <div class="flex flex-col items-end gap-2">
                                @if ($adminRow->id !== auth('platform_admin')->id())
                                    <form method="POST" action="{{ route('admin.admins.toggle', $adminRow) }}"
                                          data-confirm="{{ $adminRow->is_active ? 'Deactivate '.$adminRow->name.'? They will be signed out and cannot sign in.' : 'Activate '.$adminRow->name.'?' }}">
                                        @csrf
                                        <button type="submit" class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                            {{ $adminRow->is_active ? 'Deactivate' : 'Activate' }}
                                        </button>
                                    </form>
                                @else
                                    <span class="text-xs text-slate-400">This is you</span>
                                @endif

                                <details class="text-right">
                                    <summary class="cursor-pointer text-xs font-medium text-blue-600">Reset password</summary>
                                    <form method="POST" action="{{ route('admin.admins.reset-password', $adminRow) }}" class="mt-2 space-y-2"
                                          data-confirm="Reset the password for {{ $adminRow->name }}? Their current password will stop working.">
                                        @csrf
                                        <input type="password" name="password" placeholder="New password" required class="w-44 rounded-lg border border-slate-300 px-2 py-1 text-xs">
                                        <input type="password" name="password_confirmation" placeholder="Confirm password" required class="w-44 rounded-lg border border-slate-300 px-2 py-1 text-xs">
                                        <button type="submit" class="rounded-lg bg-slate-900 px-2.5 py-1 text-xs font-semibold text-white hover:bg-slate-700">Save password</button>
                                    </form>
                                </details>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="mt-6 max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-base font-semibold text-slate-900">Create admin</h2>
        <form method="POST" action="{{ route('admin.admins.store') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
            @csrf
            <div>
                <label class="block text-sm font-medium text-slate-700">Name</label>
                <input name="name" type="text" required value="{{ old('name') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Email</label>
                <input name="email" type="email" required value="{{ old('email') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Role</label>
                <select name="role" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                    @foreach ($roles as $value => $label)
                        <option value="{{ $value }}" @selected(old('role') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div></div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Password</label>
                <input name="password" type="password" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <p class="mt-1 text-xs text-slate-500">At least 10 characters, with letters and numbers.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Confirm password</label>
                <input name="password_confirmation" type="password" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div class="sm:col-span-2">
                <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Create admin</button>
            </div>
        </form>
    </div>
@endsection
