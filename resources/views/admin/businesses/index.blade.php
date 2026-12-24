@extends('layouts.admin')

@section('title', 'Businesses - Platform Admin')
@section('heading', 'Businesses')

@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Registered businesses</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $businesses->total() }} businesses found.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.businesses.index') }}" class="mb-5 flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Name, email or slug"
               class="min-w-0 w-full flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm sm:min-w-[200px] sm:w-auto">
        <select name="type" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm sm:w-auto">
            <option value="">All industries</option>
            @foreach ($types as $type)
                <option value="{{ $type->id }}" @selected((int) ($filters['type'] ?? 0) === $type->id)>{{ $type->name }}</option>
            @endforeach
        </select>
        <select name="status" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm sm:w-auto">
            <option value="">All statuses</option>
            <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
            <option value="suspended" @selected(($filters['status'] ?? '') === 'suspended')>Suspended</option>
        </select>
        <select name="plan" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm sm:w-auto">
            <option value="">All plans</option>
            @foreach ($plans as $plan)
                <option value="{{ $plan->id }}" @selected((int) ($filters['plan'] ?? 0) === $plan->id)>{{ $plan->name }}</option>
            @endforeach
        </select>
        <div class="flex w-full min-w-0 items-center gap-2 sm:w-auto">
            <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm sm:flex-none">
            <span class="text-slate-400">to</span>
            <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm sm:flex-none">
        </div>
        <div class="flex w-full flex-wrap gap-2 sm:w-auto">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Filter</button>
            <a href="{{ route('admin.businesses.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Reset</a>
        </div>
    </form>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-4 py-3">Business</th>
                    <th class="px-4 py-3">Industry</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Subscription</th>
                    <th class="px-4 py-3 text-right">Branches</th>
                    <th class="px-4 py-3 text-right">Members</th>
                    <th class="px-4 py-3">Registered</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($businesses as $business)
                    <tr>
                        <td class="px-4 py-3">
                            <p class="font-medium text-slate-900">{{ $business->name }}</p>
                            <p class="text-xs text-slate-500">{{ $business->email }}</p>
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ $business->type?->name }}</td>
                        <td class="px-4 py-3">
                            @if ($business->status === 'active')
                                <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">Active</span>
                            @else
                                <span class="rounded-full bg-red-50 px-2.5 py-1 text-xs font-medium text-red-700">{{ ucfirst($business->status) }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-slate-600">
                            {{ $business->latestSubscription?->plan?->name ?? '—' }}
                            @if ($business->latestSubscription)
                                <span class="text-xs text-slate-400">&middot; {{ $business->latestSubscription->status }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right text-slate-600">{{ $business->branches_count }}</td>
                        <td class="px-4 py-3 text-right text-slate-600">{{ $business->memberships_count }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $business->created_at->format('d M Y') }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('admin.businesses.show', $business) }}" class="text-sm font-medium text-blue-600 hover:underline">View</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-10 text-center text-slate-500">No businesses match these filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $businesses->links() }}</div>
@endsection
