@extends('layouts.app')

@section('title', 'Dashboard - '.$business->name)

@section('content')
    @php
        $alertsVisible = $canSeeAlerts ?? false;
        $inventoryVisible = $tenantContext->hasPermission('inventory.view');
    @endphp

    <div class="kd-dashboard space-y-4" id="dashboard-root"
         data-summary-url="{{ route('dashboard.summary') }}"
         data-alerts-read-all-url="{{ $alertsVisible ? route('notifications.read-all') : '' }}">

        {{-- Toast for AJAX actions --}}
        <div id="dash-toast" class="fixed right-4 top-20 z-[90] hidden max-w-sm rounded-xl px-4 py-3 text-sm font-semibold shadow-lg" role="status" aria-live="polite"></div>

        {{-- Header --}}
        <section class="flex flex-wrap items-end justify-between gap-3">
            <div class="min-w-0">
                <p class="text-[11px] font-black uppercase tracking-widest text-kd-secondary-text">{{ $business->name }} &middot; {{ now()->format('d M Y') }}</p>
                <h1 class="mt-1 text-2xl font-extrabold text-kd-on-surface sm:text-3xl">Welcome, {{ auth()->user()->name }}</h1>
                <p class="mt-1 text-sm font-medium text-kd-secondary-text">Here is your workspace and today's numbers.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @foreach ($quickActions as $action)
                    @if ($action['primary'])
                        <a href="{{ $action['href'] }}"
                           class="inline-flex min-h-[44px] items-center gap-2 rounded-xl bg-kd-primary-soft px-4 text-sm font-bold text-white shadow-sm transition hover:opacity-90 active:scale-[0.98]">
                            <span class="material-symbols-outlined text-[20px]">{{ $action['icon'] }}</span>
                            {{ $action['label'] }}
                        </a>
                    @endif
                @endforeach
                <button type="button" id="dash-refresh"
                        class="inline-flex min-h-[44px] items-center gap-2 rounded-xl border border-kd-outline/30 bg-white px-4 text-sm font-bold text-kd-on-surface shadow-sm transition hover:bg-kd-surface-low disabled:cursor-wait disabled:opacity-60">
                    <span class="material-symbols-outlined text-[20px] text-kd-primary" id="dash-refresh-icon">refresh</span>
                    <span id="dash-refresh-label">Refresh</span>
                </button>
            </div>
        </section>

        {{-- Notices --}}
        @if (auth()->id() === $business->owner_user_id && ! $onboardingCompleted)
            <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-orange-200 bg-orange-50 p-4 sm:p-5">
                <div class="flex items-start gap-3">
                    <span class="material-symbols-outlined text-[24px] text-orange-600">rocket_launch</span>
                    <div>
                        <p class="font-bold text-kd-on-surface">Finish your setup</p>
                        <p class="mt-0.5 text-sm text-kd-secondary-text">Add a logo, confirm tax, add a branch, invite your team and create products.</p>
                    </div>
                </div>
                <a href="{{ route('onboarding') }}" class="inline-flex min-h-[44px] items-center rounded-xl bg-orange-500 px-4 text-sm font-bold text-white hover:bg-orange-600">
                    Open setup wizard
                </a>
            </div>
        @endif

        @if (($lowStockCount ?? 0) > 0)
            <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-amber-200 bg-amber-50 p-4 sm:p-5">
                <div class="flex items-start gap-3">
                    <span class="material-symbols-outlined text-[24px] text-amber-600">warning</span>
                    <div>
                        <p class="font-bold text-kd-on-surface">Low stock alert</p>
                        <p class="mt-0.5 text-sm text-kd-secondary-text">{{ $lowStockCount }} {{ $lowStockCount === 1 ? 'item is' : 'items are' }} at or below the low stock level in your branches.</p>
                    </div>
                </div>
                @if ($inventoryVisible)
                    <a href="{{ route('inventory.index', ['low' => 1]) }}" class="inline-flex min-h-[44px] items-center rounded-xl bg-amber-500 px-4 text-sm font-bold text-white hover:bg-amber-600">View low stock</a>
                @endif
            </div>
        @endif

        @if (($legacyRefundCount ?? 0) > 0 && $tenantContext->hasPermission('reports.view'))
            <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-rose-200 bg-rose-50 p-4 sm:p-5">
                <div class="flex items-start gap-3">
                    <span class="material-symbols-outlined text-[24px] text-rose-600">history</span>
                    <div>
                        <p class="font-bold text-kd-on-surface">Legacy refunds to review</p>
                        <p class="mt-0.5 text-sm text-kd-secondary-text">{{ $legacyRefundCount }} refund(s) need review.</p>
                    </div>
                </div>
                <a href="{{ route('reports.legacy-refunds') }}" class="inline-flex min-h-[44px] items-center rounded-xl bg-rose-500 px-4 text-sm font-bold text-white hover:bg-rose-600">Review refunds</a>
            </div>
        @endif

        {{-- Stat cards --}}
        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @if ($canViewSales ?? false)
                <article class="rounded-2xl border border-kd-outline/25 bg-white p-4 shadow-sm">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-[11px] font-black uppercase tracking-widest text-kd-secondary-text">Today's sales</p>
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-kd-primary-soft/15 text-kd-primary">
                            <span class="material-symbols-outlined text-[20px]">payments</span>
                        </span>
                    </div>
                    <p class="mt-2 text-2xl font-extrabold text-kd-on-surface"><span id="dash-today-sales">{{ number_format($todaySalesTotal, 2) }}</span> <span class="text-sm font-bold text-kd-secondary-text">{{ $business->currency }}</span></p>
                    <p class="mt-1 text-sm font-medium text-kd-secondary-text"><span id="dash-today-count">{{ $todaySalesCount }}</span> {{ $todaySalesCount === 1 ? 'sale' : 'sales' }} today</p>
                </article>

                <article class="rounded-2xl border border-kd-outline/25 bg-white p-4 shadow-sm">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-[11px] font-black uppercase tracking-widest text-kd-secondary-text">This month</p>
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-kd-tertiary/10 text-kd-tertiary">
                            <span class="material-symbols-outlined text-[20px]">trending_up</span>
                        </span>
                    </div>
                    <p class="mt-2 text-2xl font-extrabold text-kd-on-surface"><span id="dash-month-sales">{{ number_format($monthSalesTotal, 2) }}</span> <span class="text-sm font-bold text-kd-secondary-text">{{ $business->currency }}</span></p>
                    <p class="mt-1 text-sm font-medium text-kd-secondary-text"><span id="dash-month-count">{{ $monthSalesCount }}</span> {{ $monthSalesCount === 1 ? 'sale' : 'sales' }} in {{ now()->format('F') }}</p>
                </article>
            @endif

            @if ($inventoryVisible)
                <article class="rounded-2xl border border-kd-outline/25 bg-white p-4 shadow-sm">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-[11px] font-black uppercase tracking-widest text-kd-secondary-text">Low stock items</p>
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-amber-100 text-amber-700">
                            <span class="material-symbols-outlined text-[20px]">inventory_2</span>
                        </span>
                    </div>
                    <p class="mt-2 text-2xl font-extrabold {{ ($lowStockCount ?? 0) > 0 ? 'text-amber-700' : 'text-kd-on-surface' }}" id="dash-low-stock">{{ $lowStockCount ?? 0 }}</p>
                    <p class="mt-1 text-sm font-medium text-kd-secondary-text">At or below the low stock level</p>
                </article>
            @endif

            <article class="rounded-2xl border border-kd-outline/25 bg-white p-4 shadow-sm">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[11px] font-black uppercase tracking-widest text-kd-secondary-text">Branches you can access</p>
                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-kd-surface-container text-kd-primary">
                        <span class="material-symbols-outlined text-[20px]">store</span>
                    </span>
                </div>
                <p class="mt-2 text-2xl font-extrabold text-kd-on-surface">{{ $branches->count() }}</p>
                <p class="mt-1 text-sm font-medium text-kd-secondary-text">{{ $branches->pluck('name')->join(', ') ?: 'No branch assigned yet' }}</p>
            </article>

            <article class="rounded-2xl border border-kd-outline/25 bg-white p-4 shadow-sm">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[11px] font-black uppercase tracking-widest text-kd-secondary-text">Subscription</p>
                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700">
                        <span class="material-symbols-outlined text-[20px]">workspace_premium</span>
                    </span>
                </div>
                <p class="mt-2 text-2xl font-extrabold text-kd-on-surface">{{ $subscription?->plan?->name ?? 'No plan' }}</p>
                <p class="mt-1 text-sm font-medium text-kd-secondary-text">
                    Status: {{ ucfirst($subscription?->status ?? 'none') }}
                    @if ($subscription?->trial_ends_at)
                        &middot; trial ends {{ $subscription->trial_ends_at->format('d M Y') }}
                    @endif
                </p>
            </article>

            <article class="rounded-2xl border border-kd-outline/25 bg-white p-4 shadow-sm">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[11px] font-black uppercase tracking-widest text-kd-secondary-text">Your permissions</p>
                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-kd-surface-container text-kd-primary">
                        <span class="material-symbols-outlined text-[20px]">verified_user</span>
                    </span>
                </div>
                <p class="mt-2 text-2xl font-extrabold text-kd-on-surface">{{ count($tenantContext->permissionSlugs()) }}</p>
                <p class="mt-1 text-sm font-medium text-kd-secondary-text">{{ $tenantContext->isOwner() ? 'Owner access' : 'Role based access' }}</p>
            </article>
        </section>

        <div class="grid gap-4 xl:grid-cols-3">
            <div class="space-y-4 xl:col-span-2">
                {{-- Alerts panel (AJAX mark all read) --}}
                @if ($alertsVisible)
                    <section id="dash-alerts-panel" class="rounded-2xl border border-kd-outline/25 bg-white p-4 shadow-sm sm:p-5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h2 class="flex items-center gap-2 text-lg font-extrabold text-kd-on-surface">
                                <span class="material-symbols-outlined text-[22px] text-kd-primary">notifications_active</span>
                                Alerts
                                <span id="dash-alert-unread" class="inline-flex min-w-[22px] items-center justify-center rounded-full bg-red-600 px-1.5 text-xs font-bold leading-5 text-white" @style(['display: none' => $unreadAlerts < 1])>{{ $unreadAlerts }}</span>
                            </h2>
                            <div class="flex items-center gap-2">
                                <button type="button" id="dash-mark-all-read"
                                        class="{{ $unreadAlerts > 0 ? '' : 'hidden' }} min-h-[40px] rounded-xl border border-kd-outline/30 bg-white px-3 text-sm font-bold text-kd-on-surface transition hover:bg-kd-surface-low disabled:cursor-wait disabled:opacity-60">
                                    Mark all as read
                                </button>
                                <a href="{{ route('notifications.index') }}" class="min-h-[40px] rounded-xl px-3 py-2 text-sm font-bold text-kd-primary hover:underline">View all</a>
                            </div>
                        </div>
                        <p class="mt-1 text-sm font-medium text-kd-secondary-text">Unread alerts for your branches.</p>

                        <div id="dash-alert-list" class="mt-4 space-y-2">
                            @forelse ($recentAlerts as $alert)
                                <div class="flex items-start gap-3 rounded-xl border {{ $alert['is_read'] ? 'border-kd-outline/20 bg-white' : 'border-kd-primary/25 bg-kd-primary-soft/5' }} p-3" data-alert-id="{{ $alert['id'] }}">
                                    <span class="mt-1.5 inline-block h-2 w-2 shrink-0 rounded-full {{ $alert['is_read'] ? 'bg-kd-outline' : 'bg-kd-primary-soft' }}"></span>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm font-bold text-kd-on-surface">{{ $alert['title'] }}</p>
                                        <p class="mt-0.5 text-sm text-kd-secondary-text">{{ $alert['message'] }}</p>
                                        <p class="mt-1 text-xs font-medium text-kd-secondary-text">{{ $alert['created_at'] }}</p>
                                    </div>
                                    @if ($alert['action_url'])
                                        <a href="{{ $alert['action_url'] }}" class="shrink-0 rounded-lg bg-kd-primary px-3 py-1.5 text-xs font-bold text-white hover:opacity-90">Open</a>
                                    @endif
                                </div>
                            @empty
                                <div class="rounded-xl border border-dashed border-kd-outline/40 bg-kd-surface-low p-5 text-center text-sm font-medium text-kd-secondary-text">
                                    No alerts right now. Low stock, customer balances, pending purchase orders and expiring batches will appear here.
                                </div>
                            @endforelse
                        </div>
                    </section>
                @endif

                {{-- Quick actions --}}
                <section class="rounded-2xl border border-kd-outline/25 bg-white p-4 shadow-sm sm:p-5">
                    <h2 class="flex items-center gap-2 text-lg font-extrabold text-kd-on-surface">
                        <span class="material-symbols-outlined text-[22px] text-kd-primary">bolt</span>
                        Quick actions
                    </h2>
                    <p class="mt-1 text-sm font-medium text-kd-secondary-text">Only the actions your role and plan allow.</p>
                    <div class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        @forelse ($quickActions as $action)
                            <a href="{{ $action['href'] }}"
                               class="group flex min-h-[56px] items-center gap-3 rounded-xl border border-kd-outline/25 bg-kd-surface-low px-3 py-2.5 text-sm font-bold text-kd-on-surface transition hover:border-kd-primary-soft hover:bg-white hover:shadow-sm">
                                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-white text-kd-primary shadow-sm transition group-hover:bg-kd-primary-soft group-hover:text-white">
                                    <span class="material-symbols-outlined text-[21px]">{{ $action['icon'] }}</span>
                                </span>
                                <span class="min-w-0 truncate">{{ $action['label'] }}</span>
                            </a>
                        @empty
                            <p class="text-sm text-kd-secondary-text">No quick actions are available for your role.</p>
                        @endforelse
                    </div>
                </section>
            </div>

            <div class="space-y-4">
                {{-- Low stock panel (AJAX refresh) --}}
                @if ($inventoryVisible)
                    <section id="dash-low-stock-panel" class="rounded-2xl border border-kd-outline/25 bg-white p-4 shadow-sm sm:p-5">
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="flex items-center gap-2 text-lg font-extrabold text-kd-on-surface">
                                <span class="material-symbols-outlined text-[22px] text-amber-600">warning</span>
                                Low stock
                            </h2>
                            <a href="{{ route('inventory.index', ['low' => 1]) }}" class="text-sm font-bold text-kd-primary hover:underline">View all</a>
                        </div>
                        <div id="dash-low-stock-list" class="mt-3 space-y-2">
                            @forelse ($lowStockItems as $row)
                                <div class="flex items-start justify-between gap-3 rounded-xl bg-kd-surface-low px-3 py-2.5">
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-bold text-kd-on-surface">{{ $row['product'] }}</p>
                                        <p class="truncate text-xs font-medium text-kd-secondary-text">{{ $row['branch'] }}</p>
                                    </div>
                                    <span class="shrink-0 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-bold text-amber-800">{{ $row['quantity'] }} / {{ $row['threshold'] }}</span>
                                </div>
                            @empty
                                <div class="rounded-xl border border-dashed border-kd-outline/40 bg-kd-surface-low p-4 text-center text-sm font-medium text-kd-secondary-text">
                                    Stock levels are healthy.
                                </div>
                            @endforelse
                        </div>
                    </section>
                @endif

                {{-- Workspace details --}}
                <section class="rounded-2xl border border-kd-outline/25 bg-white p-4 shadow-sm sm:p-5">
                    <h2 class="flex items-center gap-2 text-lg font-extrabold text-kd-on-surface">
                        <span class="material-symbols-outlined text-[22px] text-kd-primary">badge</span>
                        Workspace details
                    </h2>
                    <dl class="mt-4 grid gap-4 text-sm">
                        <div class="grid grid-cols-2 gap-2">
                            <dt class="font-medium text-kd-secondary-text">Business name</dt>
                            <dd class="text-right font-bold text-kd-on-surface">{{ $business->name }}</dd>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <dt class="font-medium text-kd-secondary-text">Business type</dt>
                            <dd class="text-right font-bold text-kd-on-surface">{{ optional($business->type)->name }}</dd>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <dt class="font-medium text-kd-secondary-text">Business email</dt>
                            <dd class="break-all text-right font-bold text-kd-on-surface">{{ $business->email }}</dd>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <dt class="font-medium text-kd-secondary-text">Country</dt>
                            <dd class="text-right font-bold text-kd-on-surface">{{ $business->country }}</dd>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <dt class="font-medium text-kd-secondary-text">Currency / time zone</dt>
                            <dd class="text-right font-bold text-kd-on-surface">{{ $business->currency }} / {{ $business->timezone }}</dd>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <dt class="font-medium text-kd-secondary-text">Default branch</dt>
                            <dd class="text-right font-bold text-kd-on-surface">{{ $branches->firstWhere('is_default', true)?->name ?? '—' }}</dd>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <dt class="font-medium text-kd-secondary-text">Branch access</dt>
                            <dd class="text-right font-bold text-kd-on-surface">{{ $tenantContext->hasBranchRestriction() ? 'Assigned branches only' : 'All branches' }}</dd>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <dt class="font-medium text-kd-secondary-text">Your status</dt>
                            <dd class="text-right font-bold text-kd-on-surface">{{ ucfirst($tenantMembership->status) }}</dd>
                        </div>
                    </dl>
                </section>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    var root = document.getElementById('dashboard-root');
    if (!root) return;

    var summaryUrl = root.dataset.summaryUrl;
    var readAllUrl = root.dataset.alertsReadAllUrl || '';
    var csrf = document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').content : '';
    var toast = document.getElementById('dash-toast');
    var toastTimer = null;

    function showToast(type, message) {
        if (!toast) return;
        toast.textContent = message;
        toast.classList.remove('hidden', 'bg-emerald-600', 'bg-red-600', 'text-white');
        toast.classList.add(type === 'error' ? 'bg-red-600' : 'bg-emerald-600', 'text-white');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { toast.classList.add('hidden'); }, 3500);
    }

    function setText(id, value) {
        var el = document.getElementById(id);
        if (el) el.textContent = value;
    }

    function money(value) {
        return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function updateAlertBadges(unread) {
        document.querySelectorAll('[data-alert-badge]').forEach(function (badge) {
            badge.textContent = unread;
            badge.style.display = unread < 1 ? 'none' : '';
        });
    }

    function makeEl(tag, className, text) {
        var el = document.createElement(tag);
        if (className) el.className = className;
        if (text !== undefined && text !== null) el.textContent = text;
        return el;
    }

    function renderAlerts(alerts, unread) {
        var list = document.getElementById('dash-alert-list');
        var badge = document.getElementById('dash-alert-unread');
        var button = document.getElementById('dash-mark-all-read');

        if (badge) {
            badge.textContent = unread;
            badge.style.display = unread < 1 ? 'none' : '';
        }
        if (button) button.classList.toggle('hidden', unread < 1);
        updateAlertBadges(unread);
        if (!list) return;

        list.innerHTML = '';
        if (!alerts || alerts.length === 0) {
            list.appendChild(makeEl('div',
                'rounded-xl border border-dashed border-kd-outline/40 bg-kd-surface-low p-5 text-center text-sm font-medium text-kd-secondary-text',
                'No alerts right now. Low stock, customer balances, pending purchase orders and expiring batches will appear here.'));
            return;
        }

        alerts.forEach(function (alert) {
            var row = makeEl('div',
                'flex items-start gap-3 rounded-xl border p-3 ' + (alert.is_read ? 'border-kd-outline/20 bg-white' : 'border-kd-primary/25 bg-kd-primary-soft/5'));
            row.dataset.alertId = alert.id;

            row.appendChild(makeEl('span',
                'mt-1.5 inline-block h-2 w-2 shrink-0 rounded-full ' + (alert.is_read ? 'bg-kd-outline' : 'bg-kd-primary-soft')));

            var body = makeEl('div', 'min-w-0 flex-1');
            body.appendChild(makeEl('p', 'text-sm font-bold text-kd-on-surface', alert.title));
            body.appendChild(makeEl('p', 'mt-0.5 text-sm text-kd-secondary-text', alert.message));
            if (alert.created_at) body.appendChild(makeEl('p', 'mt-1 text-xs font-medium text-kd-secondary-text', alert.created_at));
            row.appendChild(body);

            if (alert.action_url) {
                var link = makeEl('a', 'shrink-0 rounded-lg bg-kd-primary px-3 py-1.5 text-xs font-bold text-white hover:opacity-90', 'Open');
                link.href = alert.action_url;
                row.appendChild(link);
            }

            list.appendChild(row);
        });
    }

    function renderLowStock(items, count) {
        setText('dash-low-stock', count);
        var list = document.getElementById('dash-low-stock-list');
        if (!list) return;

        list.innerHTML = '';
        if (!items || items.length === 0) {
            list.appendChild(makeEl('div',
                'rounded-xl border border-dashed border-kd-outline/40 bg-kd-surface-low p-4 text-center text-sm font-medium text-kd-secondary-text',
                'Stock levels are healthy.'));
            return;
        }

        items.forEach(function (row) {
            var wrap = makeEl('div', 'flex items-start justify-between gap-3 rounded-xl bg-kd-surface-low px-3 py-2.5');
            var left = makeEl('div', 'min-w-0');
            left.appendChild(makeEl('p', 'truncate text-sm font-bold text-kd-on-surface', row.product));
            left.appendChild(makeEl('p', 'truncate text-xs font-medium text-kd-secondary-text', row.branch));
            wrap.appendChild(left);
            wrap.appendChild(makeEl('span', 'shrink-0 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-bold text-amber-800', row.quantity + ' / ' + row.threshold));
            list.appendChild(wrap);
        });
    }

    function applySummary(data) {
        if (data.todaySalesTotal !== undefined) setText('dash-today-sales', money(data.todaySalesTotal));
        if (data.todaySalesCount !== undefined) setText('dash-today-count', data.todaySalesCount);
        if (data.monthSalesTotal !== undefined) setText('dash-month-sales', money(data.monthSalesTotal));
        if (data.monthSalesCount !== undefined) setText('dash-month-count', data.monthSalesCount);

        if (data.lowStockCount !== undefined) {
            renderLowStock(data.lowStockItems || [], data.lowStockCount);
        }
        if (data.canSeeAlerts) {
            renderAlerts(data.recentAlerts || [], data.unreadAlerts || 0);
        }
    }

    function requestJson(url, options) {
        return fetch(url, options).then(function (response) {
            var type = response.headers.get('content-type') || '';
            var parse = type.indexOf('application/json') !== -1 ? response.json() : Promise.resolve(null);
            return parse.then(function (body) {
                if (!response.ok) {
                    var message = body && body.message ? body.message : 'Request failed (' + response.status + ').';
                    throw new Error(message);
                }
                return body || {};
            });
        });
    }

    var refreshButton = document.getElementById('dash-refresh');
    var refreshIcon = document.getElementById('dash-refresh-icon');
    var refreshLabel = document.getElementById('dash-refresh-label');

    document.addEventListener('click', function (event) {
        var refresh = event.target.closest('#dash-refresh');
        if (refresh) {
            if (refresh.disabled) return;
            refresh.disabled = true;
            if (refreshLabel) refreshLabel.textContent = 'Refreshing...';
            if (refreshIcon) refreshIcon.classList.add('animate-spin');

            requestJson(summaryUrl, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (data) {
                    applySummary(data);
                    showToast('success', 'Dashboard refreshed.');
                })
                .catch(function (error) {
                    showToast('error', error.message || 'Could not refresh the dashboard.');
                })
                .finally(function () {
                    refresh.disabled = false;
                    if (refreshLabel) refreshLabel.textContent = 'Refresh';
                    if (refreshIcon) refreshIcon.classList.remove('animate-spin');
                });
            return;
        }

        var markAll = event.target.closest('#dash-mark-all-read');
        if (markAll) {
            if (!readAllUrl || markAll.disabled) return;
            markAll.disabled = true;
            markAll.textContent = 'Saving...';

            requestJson(readAllUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
                .then(function (data) {
                    var unread = data.unread || 0;
                    document.querySelectorAll('#dash-alert-list [data-alert-id]').forEach(function (row) {
                        row.className = 'flex items-start gap-3 rounded-xl border p-3 border-kd-outline/20 bg-white';
                        var dot = row.querySelector('span');
                        if (dot) dot.className = 'mt-1.5 inline-block h-2 w-2 shrink-0 rounded-full bg-kd-outline';
                    });
                    var badge = document.getElementById('dash-alert-unread');
                    if (badge) {
                        badge.textContent = unread;
                        badge.style.display = unread < 1 ? 'none' : '';
                    }
                    updateAlertBadges(unread);
                    markAll.classList.add('hidden');
                    showToast('success', 'All alerts marked as read.');
                })
                .catch(function (error) {
                    showToast('error', error.message || 'Could not mark alerts as read.');
                    markAll.textContent = 'Mark all as read';
                })
                .finally(function () {
                    markAll.disabled = false;
                    markAll.textContent = 'Mark all as read';
                });
        }
    });
})();
</script>
@endpush
