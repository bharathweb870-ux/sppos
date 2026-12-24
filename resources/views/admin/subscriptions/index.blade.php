@extends('layouts.admin')

@section('title', 'Subscriptions - Platform Admin')
@section('heading', 'Subscriptions')

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-slate-900">Business subscriptions</h1>
        <p class="mt-1 text-sm text-slate-500">{{ $subscriptions->total() }} subscriptions found.</p>
    </div>

    <form method="GET" action="{{ route('admin.subscriptions.index') }}" class="mb-5 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-5">
        <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Business name or email"
               class="rounded-lg border border-slate-300 px-3 py-2 text-sm lg:col-span-2">
        <select name="status" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
            <option value="">All statuses</option>
            @foreach ($statuses as $value => $label)
                <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="plan" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
            <option value="">All plans</option>
            @foreach ($plans as $plan)
                <option value="{{ $plan->id }}" @selected((int) ($filters['plan'] ?? 0) === $plan->id)>{{ $plan->name }}</option>
            @endforeach
        </select>
        <div class="flex gap-2">
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Filter</button>
            <a href="{{ route('admin.subscriptions.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Reset</a>
        </div>
    </form>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-4 py-3">Business</th>
                    <th class="px-4 py-3">Plan</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Cycle</th>
                    <th class="px-4 py-3">Trial ends</th>
                    <th class="px-4 py-3">Ends</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($subscriptions as $subscription)
                    <tr>
                        <td class="px-4 py-3">
                            <p class="font-medium text-slate-900">{{ $subscription->business?->name ?? '—' }}</p>
                            <p class="text-xs text-slate-500">{{ $subscription->business?->email }}</p>
                        </td>
                        <td class="px-4 py-3 text-slate-700">{{ $subscription->plan?->name ?? '—' }}</td>
                        <td class="px-4 py-3 text-slate-700">{{ ucfirst(str_replace('_', ' ', $subscription->status)) }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ ucfirst($subscription->billing_cycle) }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $subscription->trial_ends_at?->format('d M Y') ?? '—' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $subscription->ends_at?->format('d M Y') ?? '—' }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('admin.subscriptions.edit', $subscription) }}" class="text-sm font-medium text-blue-600 hover:underline">Manage</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500">No subscriptions match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $subscriptions->links() }}</div>
@endsection
