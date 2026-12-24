@extends('layouts.app')

@section('title', 'Branches - '.$business->name)

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-slate-900">Branches</h1>
        <p class="mt-1 text-sm text-slate-500">
            Branches used: {{ $entitlements->branchCount($business) }} of
            {{ $entitlements->branchLimit($business) ?? 'unlimited' }} allowed by your plan.
        </p>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
                <table class="min-w-full text-left text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Branch</th>
                            <th class="px-4 py-3">Code</th>
                            <th class="px-4 py-3">Contact</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Staff</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($branches as $branch)
                            <tr>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-slate-900">{{ $branch->name }}</p>
                                    <p class="text-xs text-slate-500">{{ $branch->address ?? 'No address' }}</p>
                                </td>
                                <td class="px-4 py-3 text-slate-600">{{ $branch->code }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $branch->phone ?? '—' }}</td>
                                <td class="px-4 py-3">
                                    @if ($branch->is_active)
                                        <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">Active</span>
                                    @else
                                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">Paused</span>
                                    @endif
                                    @if ($branch->is_default)
                                        <span class="ml-1 rounded-full bg-blue-50 px-2.5 py-1 text-xs font-medium text-blue-700">Default</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right text-slate-600">{{ $branch->employees_count }}</td>
                                <td class="px-4 py-3 text-right">
                                    @if ($tenantContext->hasPermission('branches.edit'))
                                        <a href="{{ route('branches.edit', $branch) }}" class="text-sm font-medium text-blue-600 hover:underline">Edit</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">Add a branch</h2>

                @if ($tenantContext->hasPermission('branches.create') && $entitlements->canAddBranch($business))
                    <form method="POST" action="{{ route('branches.store') }}" class="mt-4 space-y-3">
                        @csrf
                        <div>
                            <label for="name" class="block text-sm font-medium text-slate-700">Branch name</label>
                            <input id="name" name="name" type="text" required value="{{ old('name') }}"
                                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        </div>
                        <div>
                            <label for="code" class="block text-sm font-medium text-slate-700">Branch code</label>
                            <input id="code" name="code" type="text" required value="{{ old('code') }}" placeholder="e.g. DOWNTOWN"
                                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm uppercase focus:border-slate-900 focus:outline-none">
                        </div>
                        <div>
                            <label for="address" class="block text-sm font-medium text-slate-700">Address</label>
                            <input id="address" name="address" type="text" value="{{ old('address') }}"
                                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        </div>
                        <div>
                            <label for="phone" class="block text-sm font-medium text-slate-700">Phone</label>
                            <input id="phone" name="phone" type="text" value="{{ old('phone') }}"
                                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        </div>
                        <button type="submit" class="w-full rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add branch</button>
                    </form>
                @else
                    <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                        @if (! $tenantContext->hasPermission('branches.create'))
                            Your role does not allow adding branches.
                        @else
                            Your current plan does not allow more branches. Upgrade your plan to add more.
                        @endif
                    </p>
                @endif
            </div>
        </div>
    </div>
@endsection
