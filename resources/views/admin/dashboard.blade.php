@extends('layouts.admin')

@section('title', 'Platform dashboard - '.config('app.name'))
@section('heading', 'Platform dashboard')

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-slate-900">Platform overview</h1>
        <p class="mt-1 text-sm text-slate-500">Signed in as {{ $admin->name }} ({{ $admin->roleLabel() }})</p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Total businesses</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($stats['total_businesses']) }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ $stats['new_registrations'] }} new this month</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Active businesses</p>
            <p class="mt-2 text-2xl font-semibold text-emerald-700">{{ number_format($stats['active_businesses']) }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ $stats['suspended_businesses'] }} suspended</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Trial businesses</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($stats['trial_businesses']) }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ $stats['expired_subscriptions'] }} expired / trial ended</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Total users</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($stats['total_users']) }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ number_format($stats['total_branches']) }} branches</p>
        </div>
    </div>

    @if ($canViewFinancials)
        <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Monthly recurring revenue</p>
                <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($stats['mrr'], 2) }}</p>
                <p class="mt-1 text-sm text-slate-500">Active paid subscriptions</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Subscription revenue</p>
                <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($stats['subscription_revenue'], 2) }}</p>
                <p class="mt-1 text-sm text-slate-500">All paid payments</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Pending payments</p>
                <p class="mt-2 text-2xl font-semibold text-amber-600">{{ number_format($stats['pending_payments_count']) }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ number_format($stats['pending_payments_amount'], 2) }} waiting</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">New registrations</p>
                <p class="mt-2 text-2xl font-semibold text-slate-900">{{ number_format($stats['new_registrations']) }}</p>
                <p class="mt-1 text-sm text-slate-500">This month</p>
            </div>
        </div>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">Business growth</h2>
            <p class="mt-1 text-xs text-slate-500">New businesses registered per month (last 6 months)</p>
            <div class="mt-4 h-64">
                <canvas id="growthChart"></canvas>
            </div>
        </div>

        @if ($canViewFinancials)
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900">Subscription revenue</h2>
                <p class="mt-1 text-xs text-slate-500">Paid payments per month (last 6 months)</p>
                <div class="mt-4 h-64">
                    <canvas id="revenueChart"></canvas>
                </div>
            </div>
        @endif

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">Subscription distribution</h2>
            <p class="mt-1 text-xs text-slate-500">Subscriptions by plan</p>
            <div class="mt-4 h-64">
                <canvas id="distributionChart"></canvas>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (!window.Chart) {
        return;
    }

    const growth = @json($growthChart);
    const revenue = @json($revenueChart);
    const distribution = @json($distributionChart);

    new window.Chart(document.getElementById('growthChart'), {
        type: 'line',
        data: {
            labels: growth.labels,
            datasets: [{
                label: 'New businesses',
                data: growth.data,
                borderColor: '#2563eb',
                backgroundColor: 'rgba(37, 99, 235, 0.12)',
                fill: true,
                tension: 0.35,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
        },
    });

    const revenueCanvas = document.getElementById('revenueChart');
    if (revenueCanvas) {
        new window.Chart(revenueCanvas, {
            type: 'bar',
            data: {
                labels: revenue.labels,
                datasets: [{
                    label: 'Revenue',
                    data: revenue.data,
                    backgroundColor: '#f97316',
                    borderRadius: 6,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: { y: { beginAtZero: true } },
            },
        });
    }

    new window.Chart(document.getElementById('distributionChart'), {
        type: 'doughnut',
        data: {
            labels: distribution.labels,
            datasets: [{
                data: distribution.data,
                backgroundColor: ['#1e293b', '#2563eb', '#f97316', '#10b981', '#8b5cf6', '#94a3b8'],
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom' } },
        },
    });
});
</script>
@endpush
