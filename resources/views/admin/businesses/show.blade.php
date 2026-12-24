@extends('layouts.admin')

@section('title', $business->name.' - Platform Admin')
@section('heading', 'Business profile')

@section('content')
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('admin.businesses.index') }}" class="text-sm text-slate-500 hover:underline">&larr; All businesses</a>
            <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $business->name }}</h1>
            <p class="mt-1 text-sm text-slate-500">
                {{ $business->type?->name }} &middot; {{ $business->country }} &middot; {{ $business->currency }} / {{ $business->timezone }}
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($business->status === 'active')
                <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-medium text-emerald-700">Active</span>
            @else
                <span class="rounded-full bg-red-50 px-3 py-1 text-xs font-medium text-red-700">{{ ucfirst($business->status) }}</span>
            @endif

            @if ($admin->isSuperAdmin())
                @if ($business->status === 'active')
                    <form method="POST" action="{{ route('admin.businesses.suspend', $business) }}" class="flex flex-wrap items-center gap-2"
                          data-confirm="Suspend {{ $business->name }}? Its users will lose access to the workspace until you activate it again.">
                        @csrf
                        <input type="text" name="reason" placeholder="Reason (optional)" maxlength="255"
                               class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                        <button type="submit" class="rounded-lg bg-red-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-red-700">Suspend business</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('admin.businesses.activate', $business) }}"
                          data-confirm="Activate {{ $business->name }}? Its users will get access to the workspace again.">
                        @csrf
                        <button type="submit" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-emerald-700">Activate business</button>
                    </form>
                @endif
            @endif
        </div>
    </div>

    @if ($business->status === 'suspended')
        <div class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            Suspended {{ $business->suspended_at?->format('d M Y H:i') }}
            @if ($business->suspension_reason) &middot; Reason: {{ $business->suspension_reason }} @endif
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        @foreach ([
            'Branches' => $counts['branches'],
            'Members' => $counts['memberships'],
            'Employees' => $counts['employees'],
            'Products' => $counts['products'],
            'Categories' => $counts['categories'],
        ] as $label => $value)
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ $label }}</p>
                <p class="mt-1 text-xl font-semibold text-slate-900">{{ number_format($value) }}</p>
            </div>
        @endforeach
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">Business details</h2>
            <dl class="mt-4 space-y-3 text-sm">
                <div class="flex justify-between gap-4"><dt class="text-slate-500">Contact email</dt><dd class="text-slate-900">{{ $business->email }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-slate-500">Mobile</dt><dd class="text-slate-900">{{ $business->mobile ?? '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-slate-500">Address</dt><dd class="text-right text-slate-900">{{ $business->address ?? '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-slate-500">Slug</dt><dd class="text-slate-900">{{ $business->slug }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-slate-500">Registered</dt><dd class="text-slate-900">{{ $business->created_at->format('d M Y H:i') }}</dd></div>
            </dl>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">Internal notes</h2>
            <p class="mt-1 text-xs text-slate-500">Only platform admins can see these notes.</p>
            <form method="POST" action="{{ route('admin.businesses.notes', $business) }}" class="mt-3">
                @csrf
                @method('PATCH')
                <textarea name="internal_notes" rows="5" maxlength="5000"
                          class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">{{ old('internal_notes', $business->internal_notes) }}</textarea>
                <button type="submit" class="mt-2 rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-semibold text-white hover:bg-slate-700">Save notes</button>
            </form>
        </div>
    </div>

    <div class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="text-base font-semibold text-slate-900">Subscription history</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-slate-200 text-xs uppercase text-slate-500">
                    <tr>
                        <th class="py-2 pr-4">Plan</th>
                        <th class="py-2 pr-4">Status</th>
                        <th class="py-2 pr-4">Cycle</th>
                        <th class="py-2 pr-4">Trial ends</th>
                        <th class="py-2 pr-4">Ends</th>
                        @if ($admin->canViewFinancials())
                            <th class="py-2"></th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($subscriptions as $subscription)
                        <tr>
                            <td class="py-2 pr-4 font-medium text-slate-800">{{ $subscription->plan?->name ?? '—' }}</td>
                            <td class="py-2 pr-4 text-slate-600">{{ ucfirst(str_replace('_', ' ', $subscription->status)) }}</td>
                            <td class="py-2 pr-4 text-slate-600">{{ ucfirst($subscription->billing_cycle) }}</td>
                            <td class="py-2 pr-4 text-slate-600">{{ $subscription->trial_ends_at?->format('d M Y') ?? '—' }}</td>
                            <td class="py-2 pr-4 text-slate-600">{{ $subscription->ends_at?->format('d M Y') ?? '—' }}</td>
                            @if ($admin->canViewFinancials())
                                <td class="py-2 text-right">
                                    <a href="{{ route('admin.subscriptions.edit', $subscription) }}" class="text-sm font-medium text-blue-600 hover:underline">Manage</a>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-4 text-slate-500">No subscriptions yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($admin->canViewFinancials())
        <div class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">Payment history</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs uppercase text-slate-500">
                        <tr>
                            <th class="py-2 pr-4">Invoice</th>
                            <th class="py-2 pr-4">Plan</th>
                            <th class="py-2 pr-4 text-right">Amount</th>
                            <th class="py-2 pr-4">Status</th>
                            <th class="py-2 pr-4">Method</th>
                            <th class="py-2">Paid at</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($payments as $payment)
                            <tr>
                                <td class="py-2 pr-4 font-medium text-slate-800">{{ $payment->invoice_number }}</td>
                                <td class="py-2 pr-4 text-slate-600">{{ $payment->plan?->name ?? '—' }}</td>
                                <td class="py-2 pr-4 text-right text-slate-800">{{ $payment->currency }} {{ number_format((float) $payment->amount, 2) }}</td>
                                <td class="py-2 pr-4 text-slate-600">{{ ucfirst($payment->status) }}</td>
                                <td class="py-2 pr-4 text-slate-600">{{ $payment->method ? ucfirst(str_replace('_', ' ', $payment->method)) : '—' }}</td>
                                <td class="py-2 text-slate-600">{{ $payment->paid_at?->format('d M Y') ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-4 text-slate-500">No payments recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
